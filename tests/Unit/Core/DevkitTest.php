<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use FilesystemIterator;
use KaririCode\Devkit\Contract\ConfigGenerator;
use KaririCode\Devkit\Contract\ToolRunner;
use KaririCode\Devkit\Core\ContainerRuntime;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DevkitConfig;
use KaririCode\Devkit\Core\GitIgnoreChange;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Core\ProjectContext;
use KaririCode\Devkit\Core\ProjectDetector;
use KaririCode\Devkit\Core\ProjectLocator;
use KaririCode\Devkit\Core\ToolsPin;
use KaririCode\Devkit\Exception\DevkitDirectoryNotWritableException;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\UnknownDevkitToolException;
use KaririCode\Devkit\Exception\UnreadableProjectFileException;
use KaririCode\Devkit\Tests\Unit\Support\SeesWarnings;
use KaririCode\Devkit\ValueObject\QualityReport;
use KaririCode\Devkit\ValueObject\QualityTool;
use KaririCode\Devkit\ValueObject\ToolResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

#[CoversClass(Devkit::class)]
#[CoversClass(UnknownDevkitToolException::class)]
#[UsesClass(ProjectContext::class)]
#[UsesClass(ProjectDetector::class)]
#[UsesClass(ProjectLocator::class)]
#[UsesClass(DevkitConfig::class)]
#[UsesClass(QualityReport::class)]
#[UsesClass(ToolResult::class)]
final class DevkitTest extends TestCase
{
    use SeesWarnings;

    private const string DEVKIT_ENTRY = "# KaririCode Devkit — generated configs and build artifacts\n.kcode/\n";

    private string $tmpDir;
    private ProjectDetector $detector;
    private Devkit $devkit;

    /** @var array<string, string|false> The environment variables a test replaced, by name, as they were before it */
    private array $replacedEnvironment = [];

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/devkit_devkit_test_' . bin2hex(random_bytes(8));
        mkdir($this->tmpDir, 0o777, true);

        // Create a minimal composer.json so ProjectDetector doesn't throw
        file_put_contents($this->tmpDir . '/composer.json', json_encode([
            'name' => 'test/project',
            'autoload' => ['psr-4' => ['Test\\' => 'src/']],
            'autoload-dev' => ['psr-4' => ['Test\\Tests\\' => 'tests/']],
        ]));

        mkdir($this->tmpDir . '/src', 0o777, true);
        mkdir($this->tmpDir . '/tests', 0o777, true);

        $this->detector = new ProjectDetector();
        $this->devkit = new Devkit($this->detector);
    }

    protected function tearDown(): void
    {
        foreach ($this->replacedEnvironment as $name => $value) {
            putenv(false === $value ? $name : $name . '=' . $value);
        }
        $this->removeDir($this->tmpDir);
    }

    #[Test]
    public function versionReturnsString(): void
    {
        $this->assertIsString(Devkit::version());
        $this->assertNotEmpty(Devkit::version());
    }

    #[Test]
    public function contextReturnsProjectContext(): void
    {
        $ctx = $this->devkit->context($this->tmpDir);
        $this->assertInstanceOf(ProjectContext::class, $ctx);
    }

    #[Test]
    public function contextLocatesProjectRootFromSubdirectory(): void
    {
        $ctx = $this->devkit->context($this->tmpDir . '/src');

        $this->assertSame(realpath($this->tmpDir), $ctx->projectRoot);
    }

    #[Test]
    public function contextIsCached(): void
    {
        $ctx1 = $this->devkit->context($this->tmpDir);
        $ctx2 = $this->devkit->context($this->tmpDir);
        $this->assertSame($ctx1, $ctx2);
    }

    #[Test]
    public function addGeneratorRegistersGenerator(): void
    {
        $generator = $this->createStub(ConfigGenerator::class);
        $generator->method('toolName')->willReturn('test-gen');

        $this->devkit->addGenerator($generator);
        // No exception = registered successfully
        $this->assertTrue(true);
    }

    #[Test]
    public function addRunnerRegistersRunner(): void
    {
        $runner = $this->createStub(ToolRunner::class);
        $runner->method('tool')->willReturn(QualityTool::Psalm);

        $this->devkit->addRunner($runner);
        $this->assertSame([QualityTool::Psalm], $this->devkit->registeredTools());
    }

    #[Test]
    public function registeredToolsReturnsToolNames(): void
    {
        $runner1 = $this->createStub(ToolRunner::class);
        $runner1->method('tool')->willReturn(QualityTool::PhpUnit);

        $runner2 = $this->createStub(ToolRunner::class);
        $runner2->method('tool')->willReturn(QualityTool::PhpStan);

        $this->devkit->addRunner($runner1);
        $this->devkit->addRunner($runner2);

        $this->assertSame([QualityTool::PhpUnit, QualityTool::PhpStan], $this->devkit->registeredTools());
    }

    #[Test]
    public function isToolAvailableReturnsTrueWhenRunnerIsAvailable(): void
    {
        $runner = $this->createStub(ToolRunner::class);
        $runner->method('tool')->willReturn(QualityTool::Rector);
        $runner->method('isAvailable')->willReturn(true);

        $this->devkit->addRunner($runner);
        $this->assertTrue($this->devkit->isToolAvailable(QualityTool::Rector));
    }

    #[Test]
    public function isToolAvailableReturnsFalseWhenRunnerNotAvailable(): void
    {
        $runner = $this->createStub(ToolRunner::class);
        $runner->method('tool')->willReturn(QualityTool::Rector);
        $runner->method('isAvailable')->willReturn(false);

        $this->devkit->addRunner($runner);
        $this->assertFalse($this->devkit->isToolAvailable(QualityTool::Rector));
    }

    #[Test]
    public function isToolAvailableReturnsFalseForUnknownTool(): void
    {
        $this->assertFalse($this->devkit->isToolAvailable(QualityTool::Rector));
    }

    #[Test]
    public function runDelegatesToRegisteredRunner(): void
    {
        $expectedResult = new ToolResult(
            toolName: 'rector',
            exitCode: 0,
            stdout: 'ok',
            stderr: '',
            elapsedSeconds: 0.1,
        );

        $runner = $this->createStub(ToolRunner::class);
        $runner->method('tool')->willReturn(QualityTool::Rector);
        $runner->method('run')->willReturn($expectedResult);

        $this->devkit->addRunner($runner);
        $result = $this->devkit->run(QualityTool::Rector, []);
        $this->assertSame($expectedResult, $result);
    }

    #[Test]
    public function runThrowsForUnknownTool(): void
    {
        $this->expectExceptionObject(UnknownDevkitToolException::notRegistered(QualityTool::Rector));
        $this->devkit->run(QualityTool::Rector, []);
    }

    #[Test]
    public function qualityRunsPipelineAndReturnsReport(): void
    {
        $result = new ToolResult(
            toolName: 'cs-fixer',
            exitCode: 0,
            stdout: '',
            stderr: '',
            elapsedSeconds: 0.1,
        );

        $runner = $this->createStub(ToolRunner::class);
        $runner->method('tool')->willReturn(QualityTool::CsFixer);
        $runner->method('isAvailable')->willReturn(true);
        $runner->method('run')->willReturn($result);

        $this->devkit->addRunner($runner);
        $report = $this->devkit->quality([QualityTool::CsFixer]);
        $this->assertInstanceOf(QualityReport::class, $report);
        $this->assertTrue($report->passed);
    }

    #[Test]
    public function qualitySkipsUnavailableTools(): void
    {
        $runner = $this->createStub(ToolRunner::class);
        $runner->method('tool')->willReturn(QualityTool::PhpStan);
        $runner->method('isAvailable')->willReturn(false);
        $runner->method('run')->willThrowException(new RuntimeException('Should not be called'));

        $this->devkit->addRunner($runner);
        $report = $this->devkit->quality([QualityTool::PhpStan]);
        $this->assertInstanceOf(QualityReport::class, $report);
    }

    #[Test]
    public function qualityWithEmptyOnlyToolsUsesDefaultPipeline(): void
    {
        // No runners registered — should return empty report without error
        $report = $this->devkit->quality([]);
        $this->assertInstanceOf(QualityReport::class, $report);
    }

    #[Test]
    public function initCreatesConfigFiles(): void
    {
        $generator = $this->createStub(ConfigGenerator::class);
        $generator->method('toolName')->willReturn('test-gen');
        $generator->method('outputPath')->willReturn('test-config.txt');
        $generator->method('generate')->willReturn('# test config');

        $this->devkit->addGenerator($generator);
        $count = $this->devkit->init($this->tmpDir);
        $this->assertSame(1, $count);
        $this->assertFileExists($this->tmpDir . '/.kcode/test-config.txt');
    }

    #[Test]
    public function initCreatesGitIgnore(): void
    {
        $this->devkit->init($this->tmpDir);

        $this->assertSame(self::DEVKIT_ENTRY, file_get_contents($this->tmpDir . '/.gitignore'));
    }

    #[Test]
    public function ignoringTheToolchainDirectoryReportsWhatItChanged(): void
    {
        $this->assertSame(GitIgnoreChange::Created, $this->devkit->ignoreToolchainDirectory($this->tmpDir));
        $this->assertSame(GitIgnoreChange::Unchanged, $this->devkit->ignoreToolchainDirectory($this->tmpDir));
        $this->assertSame(self::DEVKIT_ENTRY, file_get_contents($this->tmpDir . '/.gitignore'));
    }

    /** The line earlier releases wrote ignores the build directory only: the toolchain beside it showed up in git. */
    #[Test]
    #[DataProvider('legacyEntries')]
    public function initReplacesTheLegacyBuildEntry(string $before, string $after): void
    {
        file_put_contents($this->tmpDir . '/.gitignore', $before);

        $this->assertSame(GitIgnoreChange::Migrated, $this->devkit->ignoreToolchainDirectory($this->tmpDir));
        $this->devkit->init($this->tmpDir);

        $this->assertSame($after, file_get_contents($this->tmpDir . '/.gitignore'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function legacyEntries(): iterable
    {
        yield 'relative' => [".kcode/build/\n", ".kcode/\n"];
        yield 'anchored, among other lines' => ["vendor/\n/.kcode/build/\ncomposer.lock\n", "vendor/\n/.kcode/\ncomposer.lock\n"];
        yield 'without a trailing slash, CRLF' => ["vendor/\r\n.kcode/build\r\n", "vendor/\r\n.kcode/\r\n"];
    }

    #[Test]
    #[DataProvider('entriesOfTheDirectory')]
    public function initLeavesAGitIgnoreThatAlreadyIgnoresTheDirectory(string $content): void
    {
        file_put_contents($this->tmpDir . '/.gitignore', $content);

        $this->assertSame(GitIgnoreChange::Unchanged, $this->devkit->ignoreToolchainDirectory($this->tmpDir));
        $this->devkit->init($this->tmpDir);

        $this->assertSame($content, file_get_contents($this->tmpDir . '/.gitignore'));
    }

    /** @return iterable<string, array{string}> */
    public static function entriesOfTheDirectory(): iterable
    {
        yield 'relative' => [".kcode/\n"];
        yield 'anchored' => ["/vendor/\n/.kcode/\n"];
        yield 'without a slash' => ['.kcode'];
        yield 'beside the legacy line' => [".kcode/build/\n.kcode/\n"];
    }

    #[Test]
    public function aLineThatOnlyMentionsTheDirectoryIsNotItsEntry(): void
    {
        $content = "# .kcode/ holds generated files\nsrc/.kcode/\nvendor/";
        file_put_contents($this->tmpDir . '/.gitignore', $content);

        $this->assertSame(GitIgnoreChange::Appended, $this->devkit->ignoreToolchainDirectory($this->tmpDir));

        $this->assertSame($content . "\n" . self::DEVKIT_ENTRY, file_get_contents($this->tmpDir . '/.gitignore'));
    }

    #[Test]
    public function cleanRemovesAndRecreatsBuildDir(): void
    {
        $this->devkit->init($this->tmpDir);
        $buildDir = $this->tmpDir . '/.kcode/build';
        file_put_contents($buildDir . '/old-file.txt', 'old');

        $this->devkit->clean($this->tmpDir);
        $this->assertDirectoryExists($buildDir);
        $this->assertFileDoesNotExist($buildDir . '/old-file.txt');
    }

    #[Test]
    public function qualityChecksWithoutChangingFilesAndPassesNoOptionToTheOtherTools(): void
    {
        $arguments = [];
        foreach ([QualityTool::CsFixer, QualityTool::Rector, QualityTool::PhpStan] as $tool) {
            $runner = $this->createStub(ToolRunner::class);
            $runner->method('tool')->willReturn($tool);
            $runner->method('isAvailable')->willReturn(true);
            $runner->method('run')->willReturnCallback(static function (array $options) use ($tool, &$arguments): ToolResult {
                $arguments[$tool->value] = $options;

                return new ToolResult($tool->value, 0, '', '', 0.0);
            });
            $this->devkit->addRunner($runner);
        }

        $report = $this->devkit->quality([QualityTool::Rector, QualityTool::PhpStan, QualityTool::CsFixer]);

        $this->assertTrue($report->passed);
        $this->assertSame(['rector' => ['--dry-run'], 'phpstan' => [], 'cs-fixer' => ['--dry-run', '--diff']], $arguments);
    }

    #[Test]
    public function installToolsHasNothingToInstallWithoutTheToolchainManifest(): void
    {
        $composer = $this->fakeComposer(exitCode: 0);

        $this->assertSame(0, $this->devkit->installTools($this->tmpDir));
        $this->assertFileDoesNotExist($composer['log']);
        $this->assertDirectoryDoesNotExist($this->tmpDir . '/.kcode/vendor');
    }

    #[Test]
    public function installToolsStopsWhenTheContainerDoesNotStart(): void
    {
        mkdir($this->tmpDir . '/.kcode');
        file_put_contents($this->tmpDir . '/.kcode/composer.json', '{}');
        $this->devkit->context($this->tmpDir);
        $docker = $this->useContainer(running: false, exitCode: 3);

        $this->assertSame(3, $this->devkit->installTools());
        $this->assertSame(['compose ps', 'compose up'], $this->dockerCalls($docker));
    }

    #[Test]
    public function installProjectDependenciesStopsWhenTheContainerDoesNotStart(): void
    {
        $this->devkit->context($this->tmpDir);
        $docker = $this->useContainer(running: false, exitCode: 4);

        $this->assertSame(4, $this->devkit->installProjectDependencies());
        $this->assertSame(['compose ps', 'compose up'], $this->dockerCalls($docker));
    }

    #[Test]
    public function lockToolsPinsNothingBeforeTheToolchainIsInstalled(): void
    {
        $this->devkit->context($this->tmpDir);

        $this->assertSame(ToolsPin::NothingInstalled, $this->devkit->lockTools());
        $this->assertFileDoesNotExist($this->tmpDir . '/devkit.lock');
    }

    #[Test]
    public function lockToolsRefusesAPinThatItCannotWrite(): void
    {
        $this->devkit->context($this->tmpDir);
        mkdir($this->tmpDir . '/.kcode');
        file_put_contents($this->tmpDir . '/.kcode/composer.lock', '{}');
        mkdir($this->tmpDir . '/devkit.lock');

        $this->expectException(DevkitDirectoryNotWritableException::class);
        $this->expectExceptionMessage('Cannot write to "' . $this->tmpDir . '/devkit.lock". Check filesystem permissions.');
        $this->devkit->lockTools();
    }

    #[Test]
    public function prepareToolchainWithoutANotifierDoesNothingOutsideAnAdoptedProject(): void
    {
        $this->devkit->context($this->tmpDir);

        $this->assertSame(0, $this->devkit->prepareToolchain());
        $this->assertDirectoryDoesNotExist($this->tmpDir . '/.kcode');
    }

    #[Test]
    public function prepareContainerGeneratesTheConfigsAndChecksTheContainer(): void
    {
        $this->devkit->context($this->tmpDir);
        $docker = $this->useContainer(running: true, exitCode: 0);

        $this->assertSame(0, $this->devkit->prepareContainer());
        $this->assertDirectoryExists($this->tmpDir . '/.kcode/build');
        $this->assertSame(self::DEVKIT_ENTRY, file_get_contents($this->tmpDir . '/.gitignore'));
        $this->assertSame(['compose ps'], $this->dockerCalls($docker));
    }

    #[Test]
    public function provisioningStopsWhenTheContainerDoesNotStart(): void
    {
        $this->replaceEnvironment('KCODE_NO_PROVISION', null);
        mkdir($this->tmpDir . '/.kcode');
        $this->devkit->context($this->tmpDir);
        $docker = $this->useContainer(running: false, exitCode: 3);
        $notes = [];

        $this->assertSame(3, $this->devkit->prepareToolchain(static function (string $note) use (&$notes): void {
            $notes[] = $note;
        }));
        $this->assertSame(['Generated 0 config file(s) in .kcode/'], $notes);
        $this->assertSame(['compose ps', 'compose up'], $this->dockerCalls($docker));
    }

    #[Test]
    public function provisioningStopsWhenTheToolchainDoesNotInstall(): void
    {
        $this->replaceEnvironment('KCODE_NO_PROVISION', null);
        mkdir($this->tmpDir . '/.kcode');
        $generator = $this->createStub(ConfigGenerator::class);
        $generator->method('toolName')->willReturn('composer');
        $generator->method('outputPath')->willReturn('composer.json');
        $generator->method('generate')->willReturn('{"require-dev": {}}');
        $this->devkit->addGenerator($generator);
        $this->devkit->context($this->tmpDir);
        $composer = $this->fakeComposer(exitCode: 5);
        $notes = [];

        $exitCode = $this->devkit->prepareToolchain(static function (string $note) use (&$notes): void {
            $notes[] = $note;
        });

        $this->assertSame(5, $exitCode);
        $this->assertSame(['Generated 1 config file(s) in .kcode/', 'Installing the toolchain into .kcode/vendor/ ...'], $notes);
        $this->assertSame(
            'install --working-dir=' . realpath($this->tmpDir) . "/.kcode --no-interaction --prefer-dist --optimize-autoloader --no-scripts\n",
            file_get_contents($composer['log']),
        );
        $this->assertDirectoryDoesNotExist($this->tmpDir . '/.kcode/vendor');
    }

    #[Test]
    public function initRefusesAToolchainDirectoryItCannotCreate(): void
    {
        file_put_contents($this->tmpDir . '/.kcode', '');

        $warnings = $this->warningsOf(function (): void {
            try {
                $this->devkit->init($this->tmpDir);
                $this->fail('init() accepted a .kcode path that is a file.');
            } catch (DevkitException $exception) {
                $this->assertSame('Cannot write to "' . realpath($this->tmpDir) . '/.kcode". Check filesystem permissions.', $exception->getMessage());
            }
        });

        $this->assertSame([], $warnings);
    }

    #[Test]
    public function initReportsNoConfigurationItDidNotWrite(): void
    {
        mkdir($this->tmpDir . '/.kcode/phpstan.neon', 0o777, true);
        $this->devkit->addGenerator($this->generator('phpstan.neon'));

        $this->assertSame([], $this->warningsOf(fn() => $this->assertRefusesToWrite('/.kcode/phpstan.neon', fn(): int => $this->devkit->init($this->tmpDir))));
        $this->assertFileDoesNotExist($this->tmpDir . '/.kcode/.state.json');
    }

    /** Without the copy, Composer would resolve versions that the project did not pin. */
    #[Test]
    public function installToolsStopsWhenItCannotUseThePinnedVersions(): void
    {
        file_put_contents($this->tmpDir . '/devkit.lock', '{"packages": []}');
        mkdir($this->tmpDir . '/.kcode/composer.lock', 0o777, true);
        file_put_contents($this->tmpDir . '/.kcode/composer.json', '{}');
        $this->devkit->context($this->tmpDir);
        $composer = $this->fakeComposer(exitCode: 0);

        $this->assertSame([], $this->warningsOf(fn() => $this->assertRefusesToWrite('/.kcode/composer.lock', $this->devkit->installTools(...))));
        $this->assertFileDoesNotExist($composer['log']);
    }

    #[Test]
    public function cleanAndPurgeSayWhatTheyCannotRemove(): void
    {
        mkdir($this->tmpDir . '/.kcode/build/reports', 0o777, true);
        file_put_contents($this->tmpDir . '/.kcode/build/reports/kept.txt', 'kept');
        $this->makeReadOnly($this->tmpDir . '/.kcode/build/reports');

        try {
            $this->assertSame([], $this->warningsOf(function (): void {
                $this->assertRefusesToWrite('/.kcode/build', fn() => $this->devkit->clean($this->tmpDir));
                $this->assertRefusesToWrite('/.kcode', fn() => $this->devkit->purge($this->tmpDir));
            }));
        } finally {
            chmod($this->tmpDir . '/.kcode/build/reports', 0o700);
        }
        $this->assertFileExists($this->tmpDir . '/.kcode/build/reports/kept.txt');
    }

    #[Test]
    public function ignoringTheToolchainDirectoryRefusesAGitIgnoreItCannotRead(): void
    {
        file_put_contents($this->tmpDir . '/.gitignore', "vendor/\n");
        chmod($this->tmpDir . '/.gitignore', 0o000);
        if (is_readable($this->tmpDir . '/.gitignore')) {
            $this->markTestSkipped('This run reads a file whose mode lets nobody read it.');
        }

        $refused = null;
        $warnings = $this->warningsOf(function () use (&$refused): void {
            try {
                $this->devkit->ignoreToolchainDirectory($this->tmpDir);
            } catch (UnreadableProjectFileException $exception) {
                $refused = $exception->path;
            }
        });

        $this->assertSame(realpath($this->tmpDir) . '/.gitignore', $refused);
        $this->assertSame([], $warnings);
    }

    #[Test]
    public function ignoringTheToolchainDirectoryRefusesAGitIgnoreItCannotWrite(): void
    {
        mkdir($this->tmpDir . '/.gitignore');

        $warnings = $this->warningsOf(function (): void {
            try {
                $this->devkit->ignoreToolchainDirectory($this->tmpDir);
                $this->fail('ignoreToolchainDirectory() accepted a .gitignore that is a directory.');
            } catch (DevkitException $exception) {
                $this->assertSame('Cannot write to "' . realpath($this->tmpDir) . '/.gitignore". Check filesystem permissions.', $exception->getMessage());
            }
        });

        $this->assertSame([], $warnings);
    }

    /**
     * Runs commands in a container whose engine is a stand-in: `ps` lists the PHP service only when it runs,
     * and every call ends with the exit code given.
     *
     * @return string The log of the calls the stand-in received
     */
    private function useContainer(bool $running, int $exitCode): string
    {
        $log = $this->tmpDir . '/docker.log';
        $list = $running ? 'echo 4f2c9a' : 'true';
        $docker = $this->script('docker', <<<SH
            #!/bin/sh
            echo "\$1 \$6" >> '{$log}'
            case " \$* " in *" ps "*) {$list} ;; esac
            exit {$exitCode}
            SH);

        $context = $this->devkit->context();
        $this->devkit->useExecutor(new ProcessExecutor($context->projectRoot, new ContainerRuntime($context, $docker, '', [])));

        return $log;
    }

    private function generator(string $outputPath): ConfigGenerator
    {
        $generator = $this->createStub(ConfigGenerator::class);
        $generator->method('outputPath')->willReturn($outputPath);
        $generator->method('generate')->willReturn('generated');

        return $generator;
    }

    /** Asserts that a call refuses, with the path under the project that it cannot write. */
    private function assertRefusesToWrite(string $path, callable $call): void
    {
        try {
            $call();
        } catch (DevkitException $refusal) {
            $this->assertSame('Cannot write to "' . realpath($this->tmpDir) . $path . '". Check filesystem permissions.', $refusal->getMessage());

            return;
        }
        $this->fail('Nothing refused ' . $path . '.');
    }

    /** Takes the write permission of a directory from its owner; skips the test when this run can write it anyway, as root can. */
    private function makeReadOnly(string $directory): void
    {
        chmod($directory, 0o500);
        clearstatcache();
        if (is_writable($directory)) {
            chmod($directory, 0o700);
            $this->markTestSkipped('This run can write a directory whose mode makes it read-only.');
        }
    }

    /** @return list<string> */
    private function dockerCalls(string $log): array
    {
        return is_file($log) ? explode("\n", trim((string) file_get_contents($log))) : [];
    }

    /**
     * Points COMPOSER_BINARY, which the host resolves Composer from, at a stand-in that logs its arguments.
     *
     * @return array{binary: string, log: string}
     */
    private function fakeComposer(int $exitCode): array
    {
        $log = $this->tmpDir . '/composer.log';
        $binary = $this->script('composer', "#!/bin/sh\necho \"\$*\" >> '{$log}'\nexit {$exitCode}\n");
        $this->replaceEnvironment('COMPOSER_BINARY', $binary);

        return ['binary' => $binary, 'log' => $log];
    }

    /** Sets an environment variable, or unsets it for null, until the test ends. */
    private function replaceEnvironment(string $name, ?string $value): void
    {
        $this->replacedEnvironment[$name] ??= getenv($name);
        putenv(null === $value ? $name : $name . '=' . $value);
    }

    private function script(string $name, string $content): string
    {
        if (! is_dir($this->tmpDir . '/bin')) {
            mkdir($this->tmpDir . '/bin');
        }
        $path = $this->tmpDir . '/bin/' . $name;
        file_put_contents($path, $content);
        chmod($path, 0o755);

        return $path;
    }

    private function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            /** @var SplFileInfo $item */
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($dir);
    }
}
