<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use FilesystemIterator;
use KaririCode\Devkit\Core\DocumentationKnowledgeExport;
use KaririCode\Devkit\Core\ProcessExecutor;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * A throw-away project for the documentation classes, which read a project
 * directory and never run its code.
 */
abstract class DocumentationProjectTestCase extends TestCase
{
    protected string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/kcode_documentation_' . bin2hex(random_bytes(6));
        mkdir($this->root, 0o700, true);
        $this->write('composer.json', '{"name": "example/library", "require": {"php": "^8.4"}}');
        $this->write('README.md', "# Example\n");
        $this->write('LICENSE', 'MIT');
    }

    protected function tearDown(): void
    {
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            /** @var SplFileInfo $item */
            $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
    }

    protected function write(string $path, string $bytes): void
    {
        $file = $this->root . '/' . $path;
        if (! is_dir(\dirname($file))) {
            mkdir(\dirname($file), 0o700, true);
        }
        file_put_contents($file, $bytes);
    }

    /**
     * The knowledge export of the project, decoded as a consumer reads it.
     *
     * @return array<array-key, mixed>
     */
    protected function export(bool $provenance = false, ?string $tag = null): array
    {
        $export = json_decode($this->encode(new DocumentationKnowledgeExport()->build($this->root, $provenance, $tag)), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($export);

        return $export;
    }

    /** @param array<array-key, mixed> $value */
    protected function encode(array $value): string
    {
        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** Commits the project and tags the commit, or skips the test when Git is unavailable. */
    protected function commit(string $tag): void
    {
        $executor = new ProcessExecutor($this->root);
        if (! $executor->execute('git', ['git', '--version'], false)->success) {
            $this->markTestSkipped('Git is unavailable.');
        }
        foreach ([
            ['init'],
            ['add', '.'],
            ['-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', '-c', 'commit.gpgsign=false', 'commit', '-m', 'Fixture'],
            ['tag', $tag],
        ] as $arguments) {
            $result = $executor->execute('git', ['git', ...$arguments], false);
            $this->assertTrue($result->success, $result->stderr);
        }
    }
}
