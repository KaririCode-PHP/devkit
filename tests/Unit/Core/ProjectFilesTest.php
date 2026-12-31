<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use Closure;
use KaririCode\Devkit\Core\DirectoryTree;
use KaririCode\Devkit\Core\ProjectFiles;
use KaririCode\Devkit\Exception\DevkitDirectoryNotWritableException;
use KaririCode\Devkit\Exception\UnreadableProjectFileException;
use KaririCode\Devkit\Tests\Unit\Support\SeesWarnings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ProjectFiles::class)]
#[CoversClass(DevkitDirectoryNotWritableException::class)]
#[CoversClass(UnreadableProjectFileException::class)]
final class ProjectFilesTest extends TestCase
{
    use SeesWarnings;

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/devkit_project_files_' . bin2hex(random_bytes(6));
        mkdir($this->root . '/directory', 0o700, true);
        file_put_contents($this->root . '/file', 'first');
    }

    protected function tearDown(): void
    {
        DirectoryTree::remove($this->root);
    }

    #[Test]
    public function changesWhatTheSystemLetsItChange(): void
    {
        ProjectFiles::write($this->root . '/file', "second\n");
        ProjectFiles::write($this->root . '/file', "third\n", FILE_APPEND);
        ProjectFiles::copy($this->root . '/file', $this->root . '/copy');
        ProjectFiles::makeDirectory($this->root . '/directory');
        ProjectFiles::makeDirectory($this->root . '/new/deeper');
        symlink($this->root . '/directory', $this->root . '/link');
        ProjectFiles::removeFile($this->root . '/link');
        ProjectFiles::removeFile($this->root . '/file');

        $this->assertSame("second\nthird\n", file_get_contents($this->root . '/copy'));
        $this->assertSame(0o755 & ~umask(), 0o777 & (int) fileperms($this->root . '/new/deeper'));
        $this->assertSame(['.', '..', 'copy', 'directory', 'new'], scandir($this->root));

        ProjectFiles::removeDirectory($this->root . '/new');
        ProjectFiles::removeDirectory($this->root . '/absent');
        $this->assertDirectoryDoesNotExist($this->root . '/new');
    }

    #[Test]
    public function emptiesADirectoryThatIsReachedThroughALinkAndKeepsTheLink(): void
    {
        mkdir($this->root . '/directory/deeper');
        file_put_contents($this->root . '/directory/deeper/cache', 'x');
        symlink($this->root . '/directory', $this->root . '/link');

        $this->assertSame([], $this->warningsOf(fn() => ProjectFiles::removeDirectory($this->root . '/link')));

        $this->assertTrue(is_link($this->root . '/link'));
        $this->assertSame(['.', '..'], scandir($this->root . '/directory'));
    }

    #[Test]
    public function refusesADirectoryThatKeepsSomething(): void
    {
        mkdir($this->root . '/directory/deeper');
        file_put_contents($this->root . '/directory/deeper/kept', 'x');
        symlink($this->root . '/directory', $this->root . '/link');
        chmod($this->root . '/directory/deeper', 0o500);
        clearstatcache();
        $writable = is_writable($this->root . '/directory/deeper');
        $refused = [];
        foreach (['/directory', '/link'] as $path) {
            try {
                ProjectFiles::removeDirectory($this->root . $path);
            } catch (DevkitDirectoryNotWritableException $exception) {
                $refused[] = $exception->path;
            }
        }
        @chmod($this->root . '/directory/deeper', 0o700);

        if ($writable) {
            $this->markTestSkipped('This run can write a directory whose mode makes it read-only.');
        }
        $this->assertSame([$this->root . '/directory', $this->root . '/link'], $refused);
    }

    #[Test]
    public function saysThatAFileIsAbsentOnlyWhereItCanLook(): void
    {
        mkdir($this->root . '/directory/deeper');
        symlink($this->root . '/directory', $this->root . '/link');
        symlink($this->root . '/nowhere', $this->root . '/dangling');
        $there = [];
        $refused = [];
        $ask = function (string $path) use (&$there, &$refused): void {
            try {
                $there[$path] = ProjectFiles::exists($this->root . $path);
            } catch (UnreadableProjectFileException $exception) {
                $refused[$path] = $exception->path;
            }
        };
        $absent = ['/absent', '/directory', '/absent/deeper/file', '/directory/file', '/link/file', '/file/below', '/dangling', '/dangling/file'];
        $warnings = $this->warningsOf(static fn(): array => array_map($ask, ['/file', ...$absent]));
        $this->assertSame([['/file' => true, ...array_fill_keys($absent, false)], [], []], [$there, $refused, $warnings]);

        $hidden = ['/directory/file', '/directory/deeper/file', '/link/file'];
        chmod($this->root . '/directory', 0o000);
        clearstatcache();
        $searchable = is_executable($this->root . '/directory');
        array_map($ask, $hidden);
        chmod($this->root . '/directory', 0o700);

        if ($searchable) {
            $this->markTestSkipped('This run can search a directory whose mode closes it.');
        }
        $this->assertSame(array_combine($hidden, array_map(fn(string $path): string => $this->root . $path, $hidden)), $refused);
    }

    #[Test]
    public function answersWithoutTheErrorHandlerAndTheLocaleOfTheProject(): void
    {
        $before = (string) setlocale(LC_MESSAGES, '0');
        $locale = setlocale(LC_MESSAGES, 'C.UTF-8', 'C');
        $handler = static fn(int $level, string $message): never => throw new RuntimeException($message);
        set_error_handler($handler);

        try {
            $this->assertFalse(ProjectFiles::exists($this->root . '/absent'));
            $this->assertSame([$handler, $locale], [set_error_handler(null), setlocale(LC_MESSAGES, '0')]);
            restore_error_handler();
        } finally {
            restore_error_handler();
            setlocale(LC_MESSAGES, $before);
        }
    }

    #[Test]
    public function saysWhetherAFileCanRunAndRefusesOneThatIsClosedToThisUser(): void
    {
        foreach (['/runs' => 0o700, '/closed' => 0o000, '/unreadable' => 0o100] as $name => $mode) {
            file_put_contents($this->root . $name, '');
            chmod($this->root . $name, $mode);
        }

        $canRun = array_map(fn(string $name): bool => ProjectFiles::isRunnable($this->root . $name), ['/runs', '/unreadable', '/file', '/absent', '/directory']);
        $this->assertSame([true, true, false, false, false], $canRun);
        if (is_readable($this->root . '/closed')) {
            $this->markTestSkipped('This run can read a file whose mode closes it.');
        }
        $this->expectExceptionObject(UnreadableProjectFileException::atPath($this->root . '/closed'));
        ProjectFiles::isRunnable($this->root . '/closed');
    }

    #[Test]
    public function readsAFileAndNamesTheOneItCannotRead(): void
    {
        $this->assertSame('first', ProjectFiles::read($this->root . '/file'));

        $refusals = [];
        $warnings = $this->warningsOf(function () use (&$refusals): void {
            foreach ([
                fn(): string => ProjectFiles::read($this->root . '/absent'),
                fn(): null => ProjectFiles::copy($this->root . '/absent', $this->root . '/copy'),
            ] as $attempt) {
                try {
                    $attempt();
                } catch (UnreadableProjectFileException $exception) {
                    $refusals[] = [$exception->path, $exception->getMessage(), $exception->getCode()];
                }
            }
        });

        $refusal = [$this->root . '/absent', 'Cannot read "' . $this->root . '/absent". Check filesystem permissions.', 9915];
        $this->assertSame([$refusal, $refusal], $refusals);
        $this->assertSame([], $warnings);
        $this->assertFileDoesNotExist($this->root . '/copy');
    }

    /** @return iterable<string, array{string, Closure(string): void}> */
    public static function changesTheSystemRefuses(): iterable
    {
        yield 'writing over a directory' => ['/directory', static fn(string $root) => ProjectFiles::write($root . '/directory', 'x')];
        yield 'writing in a missing directory' => ['/absent/file', static fn(string $root) => ProjectFiles::write($root . '/absent/file', 'x')];
        yield 'copying over a directory' => ['/directory', static fn(string $root) => ProjectFiles::copy($root . '/file', $root . '/directory')];
        yield 'a directory where a file is' => ['/file', static fn(string $root) => ProjectFiles::makeDirectory($root . '/file')];
        yield 'a directory under a file' => ['/file/under', static fn(string $root) => ProjectFiles::makeDirectory($root . '/file/under')];
        yield 'removing a missing file' => ['/absent', static fn(string $root) => ProjectFiles::removeFile($root . '/absent')];
        yield 'removing a file as a directory' => ['/file', static fn(string $root) => ProjectFiles::removeDirectory($root . '/file')];
    }

    /** @param Closure(string): void $change */
    #[DataProvider('changesTheSystemRefuses')]
    #[Test]
    public function refusesWithThePathAndWithoutAWarningOfPhp(string $path, Closure $change): void
    {
        $refusal = null;
        $warnings = $this->warningsOf(function () use ($change, &$refusal): void {
            try {
                $change($this->root);
            } catch (DevkitDirectoryNotWritableException $exception) {
                $refusal = $exception;
            }
        });

        $this->assertInstanceOf(DevkitDirectoryNotWritableException::class, $refusal);
        $this->assertSame($this->root . $path, $refusal->path);
        $this->assertSame([], $warnings);
    }
}
