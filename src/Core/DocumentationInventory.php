<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use FilesystemIterator;
use KaririCode\Devkit\Documentation\Inventory;
use KaririCode\Devkit\Documentation\Package;
use KaririCode\Devkit\Documentation\RasterFormat;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\Exception\InvalidDocumentationSourceException;
use KaririCode\Devkit\Exception\UnusableDocumentationSourceException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Read-only, deterministic inventory of documentation sources.
 *
 * Hashes identify working-tree content, not a Git commit or release.
 * No source, test, example or Markdown document is executed.
 *
 * @internal
 */
final class DocumentationInventory
{
    private const array ROOT_FILES = [
        'composer.json' => SourceRole::Package,
        'README.md' => SourceRole::Overview,
        'README.pt-br.md' => SourceRole::Translation,
        'LICENSE' => SourceRole::License,
        'CHANGELOG.md' => SourceRole::Changelog,
        'SECURITY.md' => SourceRole::Security,
        'CONTRIBUTING.md' => SourceRole::Contribution,
    ];

    private const array DIRECTORIES = [
        'docs' => ['md', 'adoc', 'rst', 'json', 'yaml', 'yml', 'php', 'csv', 'tsv', 'sh', 'png', 'jpg', 'jpeg', 'webp'],
        'src' => ['php'],
        'tests' => ['php'],
        'examples' => ['php', 'md', 'json', 'yaml', 'yml'],
    ];

    public function discover(string $root): Inventory
    {
        $sources = $this->collect($root);
        $package = $this->package($root);

        return new Inventory($package, array_values($sources), $this->issues($sources, $package));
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
        if (RasterFormat::ofExtension($extension) instanceof RasterFormat) {
            return str_starts_with($path, 'docs/assets/');
        }

        return \in_array($extension, self::DIRECTORIES[$directory], true);
    }

    /** @return array<string, Source> The sources by path */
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
            throw InvalidDocumentationSourceException::symbolicLink($path);
        }
    }

    private function source(string $root, string $path, SourceRole $role): Source
    {
        $hash = hash_file('sha256', $root . '/' . $path);
        if (false === $hash) {
            throw UnusableDocumentationSourceException::hashUnavailable($path);
        }

        return new Source($path, $role, $hash);
    }

    private function role(string $path, string $directory): SourceRole
    {
        if ('docs' !== $directory) {
            return match ($directory) {
                'src' => SourceRole::Implementation,
                'tests' => SourceRole::Test,
                'examples' => SourceRole::Example,
                default => SourceRole::Document,
            };
        }

        return match (strtolower(explode('/', $path)[1] ?? '')) {
            'adr' => SourceRole::Decision,
            'spec' => SourceRole::Specification,
            'quality' => SourceRole::Evidence,
            'assets' => RasterFormat::ofExtension(strtolower(pathinfo($path, PATHINFO_EXTENSION))) instanceof RasterFormat ? SourceRole::Asset : SourceRole::Document,
            default => SourceRole::Document,
        };
    }

    private function package(string $root): Package
    {
        $content = file_get_contents($root . '/composer.json');
        if (false === $content) {
            throw UnusableDocumentationSourceException::manifestUnreadable();
        }
        $metadata = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        if (! \is_array($metadata)) {
            throw InvalidDocumentationSourceException::invalidPackageMetadata();
        }

        return new Package(
            Decoded::string($metadata['name'] ?? null) ?? '',
            Decoded::string(Decoded::array($metadata['require'] ?? null)['php'] ?? null) ?? '',
        );
    }

    /**
     * @param array<string, Source> $sources
     * @return list<string>
     */
    private function issues(array $sources, Package $package): array
    {
        $issues = [];
        foreach (['composer.json', 'README.md', 'LICENSE'] as $required) {
            if (! isset($sources[$required])) {
                $issues[] = 'Missing required source: ' . $required;
            }
        }

        if (1 !== preg_match('~^[a-z0-9][a-z0-9_.-]*/[a-z0-9][a-z0-9_.-]*$~D', $package->name)) {
            $issues[] = 'Missing or invalid Composer package name.';
        }
        if ('' === trim($package->php)) {
            $issues[] = 'Missing Composer PHP constraint.';
        }

        return $issues;
    }
}
