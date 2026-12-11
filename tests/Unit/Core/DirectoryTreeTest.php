<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DirectoryTree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DirectoryTree::class)]
final class DirectoryTreeTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/devkit_directory_tree_' . bin2hex(random_bytes(6));
        mkdir($this->root . '/tree/nested/deeper', 0o777, true);
        mkdir($this->root . '/outside');
    }

    protected function tearDown(): void
    {
        foreach (['/outside/kept.txt', '/tree/link'] as $path) {
            if (is_file($this->root . $path) || is_link($this->root . $path)) {
                unlink($this->root . $path);
            }
        }
        foreach (['/tree/nested/deeper', '/tree/nested', '/tree', '/outside', ''] as $directory) {
            if (is_dir($this->root . $directory) && ! is_link($this->root . $directory)) {
                rmdir($this->root . $directory);
            }
        }
    }

    #[Test]
    public function removesTheDirectoryAndEverythingItHolds(): void
    {
        file_put_contents($this->root . '/tree/top.txt', 'top');
        file_put_contents($this->root . '/tree/nested/deeper/.hidden', 'hidden');

        DirectoryTree::remove($this->root . '/tree');

        $this->assertDirectoryDoesNotExist($this->root . '/tree');
    }

    #[Group('fail-closed')]
    #[Test]
    public function removesALinkWithoutFollowingIt(): void
    {
        file_put_contents($this->root . '/outside/kept.txt', 'kept');
        symlink($this->root . '/outside', $this->root . '/tree/link');

        DirectoryTree::remove($this->root . '/tree');

        $this->assertDirectoryDoesNotExist($this->root . '/tree');
        $this->assertFileExists($this->root . '/outside/kept.txt');
    }
}
