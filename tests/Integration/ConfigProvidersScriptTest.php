<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use const JSON_THROW_ON_ERROR;

use KaririCode\Devkit\Command\QualityScriptCommand;
use KaririCode\Devkit\Core\BundledFiles;
use KaririCode\Devkit\Runner\ConfigProvidersRunner;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** `kcode config:providers` on a project whose vendor/ holds the published ConfigProvider contract. */
#[CoversClass(QualityScriptCommand::class)]
#[CoversClass(ConfigProvidersRunner::class)]
#[CoversClass(BundledFiles::class)]
final class ConfigProvidersScriptTest extends KcodeTestCase
{
    private const string PASSED = "config-providers: 1 namespace(s) declared; the component was not booted\n";

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        mkdir($this->projectRoot . '/vendor', 0o700);
        // The interface that kariricode/contract publishes: a copy written here would keep passing after the original changed (Specification §19.2).
        copy(\dirname(__DIR__, 2) . '/vendor/kariricode/contract/src/Configuration/ConfigProvider.php', $this->projectRoot . '/vendor/contract.php');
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
            defaults: "['driver' => 'array', 'redis.port' => 6379, 'pool' => ['size' => 4], 'ratio' => 1.0, 'tags' => [], 'prefix' => null, 'host' => null]",
            schema: "['driver' => 'string', 'redis.port' => 'int', 'pool.size' => 'numeric', 'ratio' => 'float', 'tags' => 'array', 'prefix' => '?string', 'host' => 'string', 'clock' => \\DateTimeInterface::class, 'secret' => 'string']",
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
        yield 'a nested array under a dotted key' => ['cache', "['redis.pool' => ['size' => 'big']]", "['redis.pool.size' => 'int']", "default 'redis.pool.size' is string where the schema says int"];
        yield 'a key above another that is no array' => ['cache', "['redis.port' => 1]", "['redis' => 'string']", "default 'redis' is array where the schema says string"];
        yield 'a key written twice' => ['cache', "['redis' => [], 'redis.port' => 1]", "['redis.port' => 'int']", "default 'redis.port' and default 'redis' overlap"];
        yield 'a nested key without a type' => ['cache', "['pool' => ['size' => 4, 'sizee' => 5]]", "['pool.size' => 'int']", "default 'pool.sizee' has no type in the schema"];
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
    public function aSourceThatCannotBeReadIsNotAProjectWithoutProviders(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every file.');
        }
        file_put_contents($this->projectRoot . '/src/Hidden.php', "<?php\n");
        chmod($this->projectRoot . '/src/Hidden.php', 0o000);

        $result = $this->kcode(['config:providers']);

        $this->assertSame('config-providers: cannot read src/Hidden.php' . "\n", $result['stderr']);
        $this->assertSame('', $result['stdout']);
        $this->assertSame(2, $result['exitCode']);

        $report = $this->quality();
        $this->assertSame(['config-providers', 2], [$report['tools'][3]['tool'], $report['tools'][3]['exit_code']]);
        $this->assertFalse($report['passed']);
    }

    #[Test]
    public function theQualityPipelineChecksTheProvidersOfAProject(): void
    {
        $this->writeProvider('CacheConfigProvider', "['ttl' => 60]", "['ttl' => 'int']");

        $report = $this->quality();

        $this->assertSame(['cs-fixer', 'phpstan', 'psalm', 'config-providers', 'phpunit'], array_column($report['tools'], 'tool'));
        $this->assertSame(['passed', 0, trim(self::PASSED)], [$report['tools'][3]['status'], $report['tools'][3]['exit_code'], $report['tools'][3]['output']]);
        $this->assertTrue($report['passed']);
    }

    /** @return iterable<string, array{string, string, int, string}> */
    public static function providersThatStopThePipeline(): iterable
    {
        yield 'a disagreement' => ["['ttl' => 'hunter2']", '', 1, "default 'ttl' is string where the schema says int"];
        yield 'a provider that cannot be asked' => ["['ttl' => 60]", 'private function __construct() {}', 2, 'could not be asked: ReflectionException'];
    }

    #[Test]
    #[DataProvider('providersThatStopThePipeline')]
    public function theQualityPipelineFailsAndTellsADisagreementFromAnUnansweredQuestion(string $defaults, string $constructor, int $exitCode, string $message): void
    {
        $this->writeProvider('CacheConfigProvider', $defaults, "['ttl' => 'int']", constructor: $constructor);

        $report = $this->quality();

        $this->assertFalse($report['passed']);
        $this->assertSame(['failed', $exitCode], [$report['tools'][3]['status'], $report['tools'][3]['exit_code']]);
        $this->assertStringContainsString($message, $report['tools'][3]['output']);
        $this->assertStringNotContainsString('hunter2', $report['tools'][3]['output']);
    }

    #[Test]
    public function theCheckDoesNotApplyToAProjectThatOnlyReadsProviders(): void
    {
        file_put_contents($this->projectRoot . '/src/Builder.php', '<?php namespace KaririCode\Demo; use KaririCode\Contract\Configuration\ConfigProvider; final class Builder { public function with(ConfigProvider $provider): void {} }');

        $report = $this->quality();

        $this->assertSame(['config-providers', 'skipped', null, 'does not apply: no class of the source implements ConfigProvider'], array_values(array_intersect_key($report['tools'][4], array_flip(['tool', 'status', 'exit_code', 'output']))));
        $this->assertTrue($report['passed']);
        $this->assertStringContainsString('- config-providers does not apply: no class of the source implements ConfigProvider', $this->kcode(['quality'])['stdout']);
    }

    /** @return array{passed: bool, tools: list<array{tool: string, status: string, exit_code: int|null, output: string}>} */
    private function quality(): array
    {
        /** @var array{passed: bool, tools: list<array{tool: string, status: string, exit_code: int|null, output: string}>} $report */
        $report = json_decode($this->kcode(['quality', '--json'])['stdout'], true, 512, JSON_THROW_ON_ERROR);

        return $report;
    }

    #[Test]
    public function aProviderThatCannotBeAskedIsNotAPass(): void
    {
        $this->writeProvider('CacheConfigProvider', '[]', '[]', constructor: 'public function __construct(string $path) {}');
        $this->writeProvider('QueueConfigProvider', "['ttl' => 1]", "['ttl' => 'string']", 'queue');
        file_put_contents($this->projectRoot . '/src/Misplaced.php', '<?php namespace KaririCode\Demo; use KaririCode\Contract\Configuration\ConfigProvider; final class LostConfigProvider implements ConfigProvider {}');
        $this->writeProvider('StaticConfigProvider', '[]', '[]', 'static', 'private function __construct() {}');

        $result = $this->kcode(['config:providers']);

        $this->assertSame(
            "KaririCode\\Demo\\CacheConfigProvider: could not be asked: ArgumentCountError\n"
            . "KaririCode\\Demo\\LostConfigProvider: could not be asked: LogicException\n"
            . "KaririCode\\Demo\\QueueConfigProvider: default 'ttl' is int where the schema says string\n"
            . "KaririCode\\Demo\\StaticConfigProvider: could not be asked: ReflectionException\n",
            $result['stderr'],
        );
        $this->assertSame(2, $result['exitCode']);
    }

    #[Test]
    public function asksAProviderHoweverItIsDeclared(): void
    {
        $this->writeProvider('BaseConfigProvider', "['ttl' => 1]", "['ttl' => 'string']", 'base');
        $base = str_replace('final readonly class', 'abstract class', (string) file_get_contents($this->projectRoot . '/src/BaseConfigProvider.php'));
        file_put_contents($this->projectRoot . '/src/BaseConfigProvider.php', $base);
        file_put_contents($this->projectRoot . '/src/CacheSettings.php', '<?php namespace KaririCode\Demo; final class CacheSettings extends BaseConfigProvider {}');
        $this->writeProvider('Aliased', "['ttl' => 1]", "['ttl' => 'bool']", 'aliased');
        $aliased = str_replace(['ConfigProvider;', 'implements ConfigProvider'], ['ConfigProvider as Declares;', 'implements Declares'], (string) file_get_contents($this->projectRoot . '/src/Aliased.php'));
        file_put_contents($this->projectRoot . '/src/Aliased.php', str_replace('final readonly class', 'interface First {} final readonly class', $aliased));

        $result = $this->kcode(['config:providers']);

        $this->assertSame(
            "KaririCode\\Demo\\Aliased: default 'ttl' is int where the schema says bool\n"
            . "KaririCode\\Demo\\CacheSettings: default 'ttl' is int where the schema says string\n",
            $result['stderr'],
        );
        $this->assertSame(1, $result['exitCode']);
    }

    #[Test]
    public function codeThatEndsTheProcessIsNotAPass(): void
    {
        $this->writeProvider('CacheConfigProvider', '[]', '[]', constructor: 'public function __construct() { exit(0); }');

        $result = $this->kcode(['config:providers']);

        $this->assertSame("config-providers: the code of the project ended the process\n", $result['stderr']);
        $this->assertSame(2, $result['exitCode']);
    }

    #[Test]
    public function anAutoloaderThatStopsBeforeTheCheckIsIncomplete(): void
    {
        file_put_contents($this->projectRoot . '/vendor/autoload.php', '<?php exit(0);');
        $result = $this->kcode(['config:providers']);
        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString('the code of the project ended the process', $result['stderr']);
        $this->assertJsonResult(['config:providers', '--json'], 2, 'the code of the project ended the process');
    }

    #[Test]
    public function anAutoloaderThatThrowsIsIncompleteAndItsMessageStaysPrivate(): void
    {
        file_put_contents($this->projectRoot . '/vendor/autoload.php', '<?php throw new DomainException("private-value");');
        $result = $this->kcode(['config:providers']);

        $this->assertSame([2, '', "config-providers: vendor/autoload.php does not load: DomainException\n"], [$result['exitCode'], $result['stdout'], $result['stderr']]);
        $this->assertJsonResult(['config:providers', '--json'], 2, 'vendor/autoload.php does not load: DomainException');
    }

    #[Test]
    public function aProjectWithoutTheContractThatOnlyMentionsItPasses(): void
    {
        file_put_contents($this->projectRoot . '/vendor/autoload.php', '<?php');
        file_put_contents($this->projectRoot . '/src/Reader.php', '<?php namespace KaririCode\Demo; /** Reads what a ConfigProvider declares. */ final class Reader extends \Absent\Base {}');

        $this->assertSame(0, $this->kcode(['config:providers'])['exitCode']);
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

    #[Test]
    public function reportsTheSameCheckAsJsonWithoutChangingItsStatus(): void
    {
        $this->writeProvider('CacheConfigProvider', "['ttl' => 60]", "['ttl' => 'int']");
        $this->assertJsonResult(['config:providers', '--json'], 0, trim(self::PASSED));
        $this->writeProvider('CacheConfigProvider', "['ttl' => 'private-value']", "['ttl' => 'int']");
        $this->assertJsonResult(['config:providers', 'src', '--json'], 1, "default 'ttl' is string where the schema says int");
        $this->assertJsonResult(['config:providers', '--json', 'absent'], 2, 'must exist');
        $this->assertJsonResult(['config:providers', '--json', '--json'], 2, 'Usage:');
    }

    /** @param list<string> $arguments */
    private function assertJsonResult(array $arguments, int $status, string $output): void
    {
        $result = $this->kcode($arguments);
        $this->assertSame($status, $result['exitCode'], $result['stderr']);
        $report = json_decode($result['stdout'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('config:providers', $report['command']);
        $this->assertSame($status, $report['exit_code']);
        $this->assertSame(0 === $status, $report['passed']);
        $this->assertStringContainsString($output, $report['tools'][0]['output']);
        $this->assertStringNotContainsString('private-value', $result['stdout']);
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
