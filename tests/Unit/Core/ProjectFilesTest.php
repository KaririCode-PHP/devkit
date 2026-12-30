<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use Closure;
use KaririCode\Devkit\Core\DirectoryTree;
use KaririCode\Devkit\Core\ProjectFiles;
use KaririCode\Devkit\Exception\DevkitDirectoryNotWritableException;
use KaririCode\Devkit\Tests\Unit\Support\SeesWarnings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectFiles::class)]
#[CoversClass(DevkitDirectoryNotWritableException::class)]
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
        $this->assertDirectoryDoesNotExist($this->root . '/new');
    }

    /** @return iterable<string, array{string, Closure(string): void}> */
    public static function changesTheSystemRefuses(): iterable
    {
        yield 'writing over a directory' => ['/directory', static fn(string $root) => ProjectFiles::write($root . '/directory', 'x')];
        yield 'writing in a missing directory' => ['/absent/file', static fn(string $root) => ProjectFiles::write($root . '/absent/file', 'x')];
        yield 'copying a missing file' => ['/copy', static fn(string $root) => ProjectFiles::copy($root . '/absent', $root . '/copy')];
        yield 'a directory where a file is' => ['/file', static fn(string $root) => ProjectFiles::makeDirectory($root . '/file')];
        yield 'a directory under a file' => ['/file/under', static fn(string $root) => ProjectFiles::makeDirectory($root . '/file/under')];
        yield 'removing a missing file' => ['/absent', static fn(string $root) => ProjectFiles::removeFile($root . '/absent')];
        yield 'removing a missing directory' => ['/absent', static fn(string $root) => ProjectFiles::removeDirectory($root . '/absent')];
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
