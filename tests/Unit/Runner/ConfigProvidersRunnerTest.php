<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Runner;

use KaririCode\Devkit\Core\DirectoryTree;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Core\ProjectContext;
use KaririCode\Devkit\Runner\ConfigProvidersRunner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/** The check runs only in a project that declares a provider; ConfigProvidersScriptTest covers what it then reports. */
#[CoversClass(ConfigProvidersRunner::class)]
#[UsesClass(DirectoryTree::class)]
#[UsesClass(ProcessExecutor::class)]
#[UsesClass(ProjectContext::class)]
final class ConfigProvidersRunnerTest extends TestCase
{
    private const string PROVIDER = '<?php final class Settings implements ConfigProvider {}';

    private string $projectRoot;

    protected function setUp(): void
    {
        $this->projectRoot = sys_get_temp_dir() . '/devkit_config_providers_' . bin2hex(random_bytes(8));
        mkdir($this->projectRoot);
    }

    protected function tearDown(): void
    {
        DirectoryTree::remove($this->projectRoot);
    }

    #[Test]
    public function isNotAvailableWithoutTheSourceDirectory(): void
    {
        $this->assertFalse($this->runner()->isAvailable());
    }

    #[Test]
    public function looksForAProviderInPhpFilesOnly(): void
    {
        mkdir($this->projectRoot . '/src/Settings', recursive: true);
        file_put_contents($this->projectRoot . '/src/Settings/README.md', self::PROVIDER);
        $withoutProvider = $this->runner()->isAvailable();
        file_put_contents($this->projectRoot . '/src/Settings/Settings.php', self::PROVIDER);

        $this->assertFalse($withoutProvider);
        $this->assertTrue($this->runner()->isAvailable());
    }

    private function runner(): ConfigProvidersRunner
    {
        return new ConfigProvidersRunner(new ProcessExecutor($this->projectRoot), new ProjectContext(
            projectRoot: $this->projectRoot,
            projectName: 'kariricode/validator',
            namespace: 'KaririCode\\Validator',
            phpVersion: '8.4',
            phpstanLevel: 9,
            psalmLevel: 3,
            sourceDirs: [$this->projectRoot . '/src'],
            testDirs: [],
            excludeDirs: [],
            testSuites: [],
            coverageExclude: [],
            csFixerRules: [],
            rectorSets: [],
            toolVersions: [],
        ));
    }
}
