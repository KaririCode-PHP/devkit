<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DevkitConfig;
use KaririCode\Devkit\Exception\ConfigurationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DevkitConfig::class)]
final class DevkitConfigTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/devkit_config_test_' . bin2hex(random_bytes(8));
        mkdir($this->tmpDir, 0o777, true);
    }

    protected function tearDown(): void
    {
        // Clean up devkit.php if left
        $configPath = $this->tmpDir . '/devkit.php';
        if (file_exists($configPath)) {
            unlink($configPath);
        }
        if (is_dir($this->tmpDir)) {
            rmdir($this->tmpDir);
        }
    }

    #[Test]
    public function withoutConfigFileOverridesAreEmpty(): void
    {
        $config = new DevkitConfig($this->tmpDir);

        $this->assertFalse($config->exists);
        $this->assertFalse($config->hasOverrides());
        $this->assertSame([], $config->overrides);
    }

    #[Test]
    public function emptyConfigFileCountsAsExisting(): void
    {
        file_put_contents($this->tmpDir . '/devkit.php', '<?php return [];');

        $config = new DevkitConfig($this->tmpDir);

        $this->assertTrue($config->exists);
        $this->assertFalse($config->hasOverrides());
    }

    #[Test]
    public function getReturnsDefaultWhenKeyNotSet(): void
    {
        $config = new DevkitConfig($this->tmpDir);

        $this->assertSame(9, $config->int('phpstan_level', 9));
        $this->assertSame('8.4', $config->string('php_version', '8.4'));
    }

    #[Test]
    public function withValidConfigFileOverridesAreLoaded(): void
    {
        file_put_contents(
            $this->tmpDir . '/devkit.php',
            "<?php return ['phpstan_level' => 5, 'php_version' => '8.3'];",
        );

        $config = new DevkitConfig($this->tmpDir);

        $this->assertTrue($config->hasOverrides());
        $this->assertSame(5, $config->int('phpstan_level', 9));
        $this->assertSame('8.3', $config->string('php_version', '8.4'));
    }

    #[Test]
    public function getReturnsDefaultForUnknownKeyEvenWithConfigFile(): void
    {
        file_put_contents(
            $this->tmpDir . '/devkit.php',
            "<?php return ['phpstan_level' => 5];",
        );

        $config = new DevkitConfig($this->tmpDir);

        $this->assertSame(3, $config->int('psalm_level', 3));
    }

    #[Test]
    public function getThrowsConfigurationExceptionOnTypeMismatch(): void
    {
        file_put_contents(
            $this->tmpDir . '/devkit.php',
            "<?php return ['phpstan_level' => 'nine'];", // string instead of int
        );

        $config = new DevkitConfig($this->tmpDir);

        $this->expectException(ConfigurationException::class);
        $config->int('phpstan_level', 9); // expects int, got string
    }

    #[Test]
    public function invalidConfigFileThrowsConfigurationException(): void
    {
        file_put_contents(
            $this->tmpDir . '/devkit.php',
            "<?php return 'not an array';",
        );

        $this->expectException(ConfigurationException::class);
        new DevkitConfig($this->tmpDir);
    }

    #[Test]
    public function unreadableConfigFileThrowsConfigurationException(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every file.');
        }
        file_put_contents($this->tmpDir . '/devkit.php', '<?php return [];');
        chmod($this->tmpDir . '/devkit.php', 0o000);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Configuration file not readable: ' . $this->tmpDir . '/devkit.php');
        new DevkitConfig($this->tmpDir);
    }

    #[Test]
    public function toolVersionsReturnsEmptyArrayWhenNotConfigured(): void
    {
        $config = new DevkitConfig($this->tmpDir);

        $this->assertSame([], $config->toolVersions());
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function toolsOfAnotherShape(): iterable
    {
        yield 'a string' => ["'phpunit'", 'string', 'tools'];
        yield 'a list of names' => ["['phpunit', 'phpstan']", 'integer', 'tools[0]'];
        yield 'a constraint that is no string' => ["['phpunit' => '^12.5', 'infection/infection' => 0.35]", 'double', 'tools[infection/infection]'];
        yield 'null' => ['null', 'NULL', 'tools'];
        yield 'null constraint' => ["['phpunit' => null]", 'NULL', 'tools[phpunit]'];
    }

    #[Test]
    #[DataProvider('toolsOfAnotherShape')]
    public function toolVersionsRefusesToolsOfAnotherShape(string $tools, string $actual, string $key): void
    {
        file_put_contents($this->tmpDir . '/devkit.php', "<?php return ['tools' => {$tools}];");

        $this->expectException(ConfigurationException::class);
        $shape = 'tools' === $key ? 'an array of strings by name' : 'string';
        $this->expectExceptionMessage(\sprintf('Invalid devkit.php key "%s": Expected %s, got %s.', $key, $shape, $actual));

        new DevkitConfig($this->tmpDir)->toolVersions();
    }

    #[Test]
    public function toolVersionsReturnsToolsArrayFromConfig(): void
    {
        file_put_contents(
            $this->tmpDir . '/devkit.php',
            "<?php return ['tools' => ['phpunit' => '^11.0', 'phpstan' => '^2.0']];",
        );

        $config = new DevkitConfig($this->tmpDir);

        $this->assertSame(
            ['phpunit' => '^11.0', 'phpstan' => '^2.0'],
            $config->toolVersions(),
        );
    }

    #[Test]
    public function typedReadersReturnTheSettingOfTheirType(): void
    {
        file_put_contents($this->tmpDir . '/devkit.php', <<<'PHP'
            <?php return [
                'root_configs' => true,
                'source_dirs' => ['src', 'lib'],
                'test_suites' => ['Unit' => 'tests/Unit'],
                'cs_fixer_rules' => ['@PER-CS3x0' => true],
                'assurance' => ['profile' => 'fast'],
            ];
            PHP);

        $config = new DevkitConfig($this->tmpDir);

        $this->assertTrue($config->bool('root_configs', false));
        $this->assertSame(['src', 'lib'], $config->stringList('source_dirs', null));
        $this->assertSame(['Unit' => 'tests/Unit'], $config->stringMap('test_suites', []));
        $this->assertSame(['@PER-CS3x0' => true], $config->map('cs_fixer_rules', []));
        $this->assertSame(['profile' => 'fast'], $config->array('assurance', []));
        $this->assertNull($config->stringList('test_dirs', null));
        $this->assertSame(['tests'], $config->stringList('test_dirs', ['tests']));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function settingsOfAnotherType(): iterable
    {
        yield 'a list with a number' => ["'source_dirs' => ['src', 1]", 'stringList', 'Expected a list of strings, got array.'];
        yield 'a map for a list' => ["'exclude_dirs' => ['a' => 'src']", 'stringList', 'Expected a list of strings, got array.'];
        yield 'a suite without a directory' => ["'test_suites' => ['Unit' => true]", 'stringMap', 'Expected an array of strings by name, got array.'];
        yield 'rules as a list' => ["'cs_fixer_rules' => ['@PSR12']", 'map', 'Expected an array by name, got array.'];
        yield 'a string for a flag' => ["'root_configs' => 'yes'", 'bool', 'Expected boolean, got string.'];
        yield 'a number for a name' => ["'project_name' => 7", 'string', 'Expected string, got integer.'];
        yield 'a string for settings' => ["'docker' => 'on'", 'array', 'Expected array, got string.'];
    }

    #[Test]
    #[DataProvider('settingsOfAnotherType')]
    public function typedReadersRefuseASettingOfAnotherType(string $entry, string $reader, string $message): void
    {
        file_put_contents($this->tmpDir . '/devkit.php', "<?php return [{$entry}];");
        $config = new DevkitConfig($this->tmpDir);
        $key = (string) array_key_first($config->overrides);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage(\sprintf('Invalid devkit.php key "%s": %s', $key, $message));

        match ($reader) {
            'stringList' => $config->stringList($key, null),
            'stringMap' => $config->stringMap($key, []),
            'map' => $config->map($key, []),
            'bool' => $config->bool($key, false),
            'string' => $config->string($key, ''),
            default => $config->array($key, []),
        };
    }
}
