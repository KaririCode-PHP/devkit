<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use FilesystemIterator;
use KaririCode\Devkit\Contract\ConfigGenerator;
use KaririCode\Devkit\Contract\ToolRunner;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DevkitConfig;
use KaririCode\Devkit\Core\GitIgnoreChange;
use KaririCode\Devkit\Core\ProjectContext;
use KaririCode\Devkit\Core\ProjectDetector;
use KaririCode\Devkit\Core\ProjectLocator;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\ValueObject\QualityReport;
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
#[UsesClass(ProjectContext::class)]
#[UsesClass(ProjectDetector::class)]
#[UsesClass(ProjectLocator::class)]
#[UsesClass(DevkitConfig::class)]
#[UsesClass(QualityReport::class)]
#[UsesClass(ToolResult::class)]
final class DevkitTest extends TestCase
{
    private const string DEVKIT_ENTRY = "# KaririCode Devkit — generated configs and build artifacts\n.kcode/\n";

    private string $tmpDir;
    private ProjectDetector $detector;
    private Devkit $devkit;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/devkit_devkit_test_' . uniqid();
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
        $runner->method('toolName')->willReturn('test-runner');

        $this->devkit->addRunner($runner);
        $this->assertContains('test-runner', $this->devkit->registeredTools());
    }

    #[Test]
    public function registeredToolsReturnsToolNames(): void
    {
        $runner1 = $this->createStub(ToolRunner::class);
        $runner1->method('toolName')->willReturn('phpunit');

        $runner2 = $this->createStub(ToolRunner::class);
        $runner2->method('toolName')->willReturn('phpstan');

        $this->devkit->addRunner($runner1);
        $this->devkit->addRunner($runner2);

        $this->assertContains('phpunit', $this->devkit->registeredTools());
        $this->assertContains('phpstan', $this->devkit->registeredTools());
    }

    #[Test]
    public function isToolAvailableReturnsTrueWhenRunnerIsAvailable(): void
    {
        $runner = $this->createStub(ToolRunner::class);
        $runner->method('toolName')->willReturn('my-tool');
        $runner->method('isAvailable')->willReturn(true);

        $this->devkit->addRunner($runner);
        $this->assertTrue($this->devkit->isToolAvailable('my-tool'));
    }

    #[Test]
    public function isToolAvailableReturnsFalseWhenRunnerNotAvailable(): void
    {
        $runner = $this->createStub(ToolRunner::class);
        $runner->method('toolName')->willReturn('my-tool');
        $runner->method('isAvailable')->willReturn(false);

        $this->devkit->addRunner($runner);
        $this->assertFalse($this->devkit->isToolAvailable('my-tool'));
    }

    #[Test]
    public function isToolAvailableReturnsFalseForUnknownTool(): void
    {
        $this->assertFalse($this->devkit->isToolAvailable('nonexistent-tool'));
    }

    #[Test]
    public function runDelegatesToRegisteredRunner(): void
    {
        $expectedResult = new ToolResult(
            toolName: 'my-tool',
            exitCode: 0,
            stdout: 'ok',
            stderr: '',
            elapsedSeconds: 0.1,
        );

        $runner = $this->createStub(ToolRunner::class);
        $runner->method('toolName')->willReturn('my-tool');
        $runner->method('run')->willReturn($expectedResult);

        $this->devkit->addRunner($runner);
        $result = $this->devkit->run('my-tool', []);
        $this->assertSame($expectedResult, $result);
    }

    #[Test]
    public function runThrowsForUnknownTool(): void
    {
        $this->expectException(DevkitException::class);
        $this->devkit->run('nonexistent', []);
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
        $runner->method('toolName')->willReturn('cs-fixer');
        $runner->method('isAvailable')->willReturn(true);
        $runner->method('run')->willReturn($result);

        $this->devkit->addRunner($runner);
        $report = $this->devkit->quality(['cs-fixer']);
        $this->assertInstanceOf(QualityReport::class, $report);
        $this->assertTrue($report->passed);
    }

    #[Test]
    public function qualitySkipsUnavailableTools(): void
    {
        $runner = $this->createStub(ToolRunner::class);
        $runner->method('toolName')->willReturn('phpstan');
        $runner->method('isAvailable')->willReturn(false);
        $runner->method('run')->willThrowException(new RuntimeException('Should not be called'));

        $this->devkit->addRunner($runner);
        $report = $this->devkit->quality(['phpstan']);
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
