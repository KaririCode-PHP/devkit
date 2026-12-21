<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\QualityScriptCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** `kcode config:providers` on a project whose vendor/ holds the ConfigProvider contract. */
#[CoversClass(QualityScriptCommand::class)]
final class ConfigProvidersScriptTest extends KcodeTestCase
{
    private const string PASSED = "config-providers: 1 namespace(s) declared; the component was not booted\n";

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        mkdir($this->projectRoot . '/vendor', 0o700);
        file_put_contents($this->projectRoot . '/vendor/contract.php', <<<'PHP'
            <?php
            namespace KaririCode\Contract\Configuration;
            interface ConfigProvider
            {
                public function namespace(): string;
                public function defaults(): array;
                public function schema(): array;
            }
            PHP);
        file_put_contents($this->projectRoot . '/vendor/autoload.php', <<<'PHP'
            <?php
            require __DIR__ . '/contract.php';
            spl_autoload_register(static function (string $class): void {
                $file = dirname(__DIR__) . '/src/' . str_replace(['KaririCode\\Demo\\', '\\'], ['', '/'], $class) . '.php';
                if (is_file($file)) {
                    require $file;
                }
            });
            PHP);
    }

    #[Test]
    public function acceptsDottedNestedNullableAndOptionalKeys(): void
    {
        $this->writeProvider(
            'CacheConfigProvider',
            defaults: "['driver' => 'array', 'redis.port' => 6379, 'pool' => ['size' => 4], 'ratio' => 1.0, 'tags' => [], 'prefix' => null]",
            schema: "['driver' => 'string', 'redis.port' => 'int', 'pool.size' => 'numeric', 'ratio' => 'float', 'tags' => 'array', 'prefix' => '?string', 'clock' => \\DateTimeInterface::class, 'secret' => 'string']",
        );

        $result = $this->kcode(['config:providers']);

        $this->assertSame('', $result['stderr']);
        $this->assertSame(self::PASSED, $result['stdout']);
        $this->assertSame(0, $result['exitCode']);
    }

    #[Test]
    #[DataProvider('disagreements')]
    public function namesTheKeyThatDisagreesAndNeverItsValue(string $namespace, string $defaults, string $schema, string $problem): void
    {
        $this->writeProvider('CacheConfigProvider', $defaults, $schema, $namespace);

        $result = $this->kcode(['config:providers', 'src']);

        $this->assertSame("KaririCode\\Demo\\CacheConfigProvider: {$problem}\n", $result['stderr']);
        $this->assertSame(1, $result['exitCode']);
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function disagreements(): iterable
    {
        yield 'a default of another type' => ['cache', "['ttl' => 'a-private-value']", "['ttl' => 'int']", "default 'ttl' is string where the schema says int"];
        yield 'an integer under float' => ['cache', "['ratio' => 1]", "['ratio' => 'float']", "default 'ratio' is int where the schema says float"];
        yield 'a null default of a required key' => ['cache', "['ttl' => null]", "['ttl' => 'int']", "default 'ttl' is null where the schema says int"];
        yield 'a default without a type' => ['cache', "['ttl' => 1, 'tll' => 2]", "['ttl' => 'int']", "default 'tll' has no type in the schema"];
        yield 'a type that does not exist' => ['cache', "['ttl' => 1]", "['ttl' => 'integr']", "schema 'ttl' names 'integr', which is neither a type nor a class"];
        yield 'a descriptor that is no string' => ['cache', "['ttl' => 1]", "['ttl' => ['int']]", "schema 'ttl' is array, not the name of a type"];
        yield 'an empty namespace' => ['', '[]', '[]', 'the namespace is not one top-level key'];
        yield 'a dotted namespace' => ['app.cache', '[]', '[]', 'the namespace is not one top-level key'];
    }

    #[Test]
    public function refusesASecondOwnerOfANamespace(): void
    {
        $this->writeProvider('FirstConfigProvider', '[]', '[]');
        $this->writeProvider('SecondConfigProvider', '[]', '[]');

        $result = $this->kcode(['config:providers']);

        $this->assertSame("KaririCode\\Demo\\SecondConfigProvider: the namespace 'cache' already belongs to KaririCode\\Demo\\FirstConfigProvider\n", $result['stderr']);
        $this->assertSame(1, $result['exitCode']);
    }

    #[Test]
    public function aProviderThatCannotBeAskedIsNotAPass(): void
    {
        $this->writeProvider('CacheConfigProvider', '[]', '[]', constructor: 'public function __construct(string $path) {}');
        $this->writeProvider('QueueConfigProvider', "['ttl' => 1]", "['ttl' => 'string']", 'queue');
        file_put_contents($this->projectRoot . '/src/Misplaced.php', '<?php namespace KaririCode\Demo; final class LostConfigProvider {}');

        $result = $this->kcode(['config:providers']);

        $this->assertSame(
            "KaririCode\\Demo\\CacheConfigProvider: could not be asked: ArgumentCountError\n"
            . "KaririCode\\Demo\\LostConfigProvider: could not be asked: LogicException\n"
            . "KaririCode\\Demo\\QueueConfigProvider: default 'ttl' is int where the schema says string\n",
            $result['stderr'],
        );
        $this->assertSame(2, $result['exitCode']);
    }

    #[Test]
    public function passesAProjectThatDeclaresNoConfiguration(): void
    {
        file_put_contents($this->projectRoot . '/src/Reader.php', '<?php namespace KaririCode\Demo; /** Reads what a ConfigProvider declares. */ final class Reader {}');
        file_put_contents($this->projectRoot . '/src/functions.php', '<?php // ConfigProvider');

        $result = $this->kcode(['config:providers']);

        $this->assertSame("config-providers: 0 namespace(s) declared; the component was not booted\n", $result['stdout']);
        $this->assertSame(0, $result['exitCode'], $result['stderr']);
    }

    #[Test]
    public function refusesWhatItCannotRead(): void
    {
        $this->assertSame("Usage: kcode config:providers [<source-dir>]\n", $this->kcode(['config:providers', 'src', 'lib'])['stderr']);
        $this->assertSame(2, $this->kcode(['config:providers', '--strict'])['exitCode']);
        $this->assertSame(2, $this->kcode(['config:providers', 'absent'])['exitCode']);

        unlink($this->projectRoot . '/vendor/autoload.php');
        $result = $this->kcode(['config:providers']);

        $this->assertSame("config-providers: 'src' and vendor/autoload.php must exist; run composer install first\n", $result['stderr']);
        $this->assertSame(2, $result['exitCode']);
    }

    private function writeProvider(string $class, string $defaults, string $schema, string $namespace = 'cache', string $constructor = ''): void
    {
        file_put_contents($this->projectRoot . "/src/{$class}.php", <<<PHP
            <?php
            namespace KaririCode\\Demo;
            use KaririCode\\Contract\\Configuration\\ConfigProvider;
            final readonly class {$class} implements ConfigProvider
            {
                {$constructor}
                public function namespace(): string { return '{$namespace}'; }
                public function defaults(): array { return {$defaults}; }
                public function schema(): array { return {$schema}; }
            }
            PHP);
    }
}
