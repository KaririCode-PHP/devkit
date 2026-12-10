<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use FilesystemIterator;
use KaririCode\Devkit\Core\ExecutableSearch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

#[CoversClass(ExecutableSearch::class)]
final class ExecutableSearchTest extends TestCase
{
    private string $root;
    private string|false $path;
    private string $workingDirectory;

    protected function setUp(): void
    {
        $this->root = realpath(sys_get_temp_dir()) . '/devkit_executable_search_' . bin2hex(random_bytes(6));
        foreach (['first', 'second', 'empty'] as $directory) {
            mkdir($this->root . '/' . $directory, 0o700, true);
        }
        $this->path = getenv('PATH');
        $this->workingDirectory = (string) getcwd();
    }

    protected function tearDown(): void
    {
        putenv(false === $this->path ? 'PATH' : 'PATH=' . $this->path);
        chdir($this->workingDirectory);
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        /** @var SplFileInfo $entry */
        foreach ($entries as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($this->root);
    }

    #[Test]
    public function findsTheFirstExecutableOfThatNameInTheOrderOfPath(): void
    {
        $this->executable('first/tool');
        $this->executable('second/tool');
        putenv('PATH=' . $this->root . '/empty:' . $this->root . '/second:' . $this->root . '/first');

        $this->assertSame($this->root . '/second/tool', ExecutableSearch::onPath('tool'));
    }

    #[Test]
    public function passesOverAFileThatIsNotExecutableAndADirectoryOfThatName(): void
    {
        file_put_contents($this->root . '/first/tool', "#!/bin/sh\n");
        mkdir($this->root . '/second/tool');
        $this->executable('empty/tool');
        putenv('PATH=' . $this->root . '/first:' . $this->root . '/second:' . $this->root . '/empty');

        $this->assertSame($this->root . '/empty/tool', ExecutableSearch::onPath('tool'));
    }

    #[Test]
    public function skipsAnEmptyOrRelativeEntryOfPath(): void
    {
        // The working directory holds the tool, and so does the directory a relative entry names.
        $this->executable('tool');
        $this->executable('first/tool');
        chdir($this->root);
        putenv('PATH=:.:first:' . $this->root . '/empty');

        $this->assertNull(ExecutableSearch::onPath('tool'));
    }

    #[Test]
    public function readsADirectoryOfPathWithATrailingSlash(): void
    {
        $this->executable('first/tool');
        putenv('PATH=' . $this->root . '/first/');

        $this->assertSame($this->root . '/first/tool', ExecutableSearch::onPath('tool'));
    }

    #[Test]
    public function findsNothingForANameThatIsAPathOrWithoutPath(): void
    {
        $this->executable('first/tool');
        mkdir($this->root . '/first/nested');
        $this->executable('first/nested/tool');
        putenv('PATH=' . $this->root . '/first');
        $this->assertSame($this->root . '/first/tool', ExecutableSearch::onPath('tool'));

        $this->assertNull(ExecutableSearch::onPath('nested/tool'));
        $this->assertNull(ExecutableSearch::onPath(''));
        $this->assertNull(ExecutableSearch::onPath('missing'));
        putenv('PATH');
        $this->assertNull(ExecutableSearch::onPath('tool'));
    }

    private function executable(string $path): void
    {
        file_put_contents($this->root . '/' . $path, "#!/bin/sh\n");
        chmod($this->root . '/' . $path, 0o700);
    }
}
