<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Read-only, deterministic inventory of documentation sources.
 *
 * Hashes identify working-tree content, not a Git commit or release.
 * No source, test, example or Markdown document is executed.
 */
final class DocumentationInventory
{
    private const array ROOT_FILES = [
        'composer.json' => 'package',
        'README.md' => 'overview',
        'README.pt-br.md' => 'translation',
        'LICENSE' => 'license',
        'CHANGELOG.md' => 'changelog',
        'SECURITY.md' => 'security',
        'CONTRIBUTING.md' => 'contribution',
    ];

    private const array DIRECTORIES = [
        'docs' => ['md', 'adoc', 'rst', 'json', 'yaml', 'yml', 'php', 'csv', 'tsv', 'sh', 'png', 'jpg', 'jpeg', 'webp'],
        'src' => ['php'],
        'tests' => ['php'],
        'examples' => ['php', 'md', 'json', 'yaml', 'yml'],
    ];

    /**
     * @return array{schemaVersion: string, package: array{name: string, php: string},
     *     sources: list<array{path: string, role: string, sha256: string}>, issues: list<string>}
     */
    public function discover(string $root): array
    {
        $sources = $this->collect($root);
        $package = $this->package($root);
        $issues = $this->issues($sources, $package);

        return [
            'schemaVersion' => '1.0',
            'package' => $package,
            'sources' => array_values($sources),
            'issues' => $issues,
        ];
    }

    public function acceptsPath(string $path): bool
    {
        if (isset(self::ROOT_FILES[$path])) {
            return true;
        }

        $parts = explode('/', $path);
        $directory = $parts[0];
        if (! isset(self::DIRECTORIES[$directory]) || \count($parts) < 2) {
            return false;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (\in_array($extension, ['png', 'jpg', 'jpeg', 'webp'], true)) {
            return str_starts_with($path, 'docs/assets/');
        }

        return \in_array($extension, self::DIRECTORIES[$directory], true);
    }

    /** @return array<string, array{path: string, role: string, sha256: string}> */
    private function collect(string $root): array
    {
        $sources = [];
        foreach (self::ROOT_FILES as $path => $role) {
            $file = $root . '/' . $path;
            $this->rejectLink($file);
            if (is_file($file)) {
                $sources[$path] = $this->source($root, $path, $role);
            }
        }

        foreach (self::DIRECTORIES as $directory => $extensions) {
            foreach ($this->directoryFiles($root, $directory, $extensions) as $path) {
                if ($this->acceptsPath($path)) {
                    $sources[$path] = $this->source($root, $path, $this->role($path, $directory));
                }
            }
        }

        ksort($sources, SORT_STRING);

        return $sources;
    }

    /** @param list<string> $extensions
     *  @return iterable<string>
     */
    private function directoryFiles(string $root, string $directory, array $extensions): iterable
    {
        $base = $root . '/' . $directory;
        $this->rejectLink($base);
        if (! is_dir($base)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $file) {
            if (! $file instanceof SplFileInfo) {
                continue;
            }
            $this->rejectLink($file->getPathname());
            if ($file->isFile() && \in_array(strtolower($file->getExtension()), $extensions, true)) {
                yield str_replace('\\', '/', substr($file->getPathname(), \strlen($root) + 1));
            }
        }
    }

    private function rejectLink(string $path): void
    {
        if (is_link($path)) {
            throw new RuntimeException('Documentation source cannot be a symbolic link: ' . $path);
        }
    }

    /** @return array{path: string, role: string, sha256: string} */
    private function source(string $root, string $path, string $role): array
    {
        $hash = hash_file('sha256', $root . '/' . $path);
        if (false === $hash) {
            throw new RuntimeException('Cannot hash documentation source: ' . $path);
        }

        return ['path' => $path, 'role' => $role, 'sha256' => $hash];
    }

    private function role(string $path, string $directory): string
    {
        if ('docs' !== $directory) {
            return match ($directory) {
                'src' => 'implementation',
                'tests' => 'test',
                'examples' => 'example',
                default => 'document',
            };
        }

        return match (strtolower(explode('/', $path)[1] ?? '')) {
            'adr' => 'decision',
            'spec' => 'specification',
            'quality' => 'evidence',
            'assets' => \in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg', 'webp'], true) ? 'asset' : 'document',
            default => 'document',
        };
    }

    /** @return array{name: string, php: string} */
    private function package(string $root): array
    {
        $content = file_get_contents($root . '/composer.json');
        if (false === $content) {
            throw new RuntimeException('Cannot read composer.json.');
        }
        $metadata = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        if (! \is_array($metadata)) {
            throw new RuntimeException('composer.json must contain package metadata.');
        }

        $requirements = $metadata['require'] ?? [];
        $php = \is_array($requirements) ? ($requirements['php'] ?? null) : null;
        $name = $metadata['name'] ?? null;

        return [
            'name' => \is_string($name) ? $name : '',
            'php' => \is_string($php) ? $php : '',
        ];
    }

    /**
     * @param array<string, array{path: string, role: string, sha256: string}> $sources
     * @param array{name: string, php: string} $package
     * @return list<string>
     */
    private function issues(array $sources, array $package): array
    {
        $issues = [];
        foreach (['composer.json', 'README.md', 'LICENSE'] as $required) {
            if (! isset($sources[$required])) {
                $issues[] = 'Missing required source: ' . $required;
            }
        }

        if (1 !== preg_match('~^[a-z0-9][a-z0-9_.-]*/[a-z0-9][a-z0-9_.-]*$~D', $package['name'])) {
            $issues[] = 'Missing or invalid Composer package name.';
        }
        if ('' === trim($package['php'])) {
            $issues[] = 'Missing Composer PHP constraint.';
        }

        return $issues;
    }
}
