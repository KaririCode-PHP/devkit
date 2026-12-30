<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use FilesystemIterator;
use KaririCode\Devkit\Documentation\Inventory;
use KaririCode\Devkit\Documentation\Package;
use KaririCode\Devkit\Documentation\PackageName;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceFolder;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\Exception\InvalidDocumentationSourceException;
use KaririCode\Devkit\Exception\UnusableDocumentationSourceException;
use KaririCode\Devkit\ValueObject\Sha256;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Finds the files that the documentation of a project is built from, gives each its role and its digest, and says which
 * required ones are missing.
 *
 * A digest identifies a file as it is on disk, not as a commit or a release has it. A symbolic link among the sources
 * is refused.
 *
 * @internal
 */
final class DocumentationInventory
{
    private const string MANIFEST = 'composer.json';

    /** The files of the project's root that are sources, and what each of them is. */
    private const array ROOT_FILES = [
        self::MANIFEST => SourceRole::Package,
        'README.md' => SourceRole::Overview,
        'README.pt-br.md' => SourceRole::Translation,
        'LICENSE' => SourceRole::License,
        'CHANGELOG.md' => SourceRole::Changelog,
        'SECURITY.md' => SourceRole::Security,
        'CONTRIBUTING.md' => SourceRole::Contribution,
    ];

    private const array REQUIRED_FILES = [self::MANIFEST, 'README.md', 'LICENSE'];

    public function discover(string $root): Inventory
    {
        $sources = $this->collect($root);
        $package = $this->package($root);

        return new Inventory($package, array_values($sources), $this->issues($sources, $package));
    }

    /** Whether a file at the path is a documentation source of its project. */
    public function acceptsPath(string $path): bool
    {
        return isset(self::ROOT_FILES[$path]) || true === SourceFolder::ofPath($path)?->accepts($path);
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

        foreach (SourceFolder::cases() as $folder) {
            foreach ($this->files($root, $folder) as $path) {
                if ($folder->accepts($path)) {
                    $sources[$path] = $this->source($root, $path, $folder->role($path));
                }
            }
        }

        ksort($sources, SORT_STRING);

        return $sources;
    }

    /** @return iterable<string> The path of every file of a folder; a symbolic link among them is refused */
    private function files(string $root, SourceFolder $folder): iterable
    {
        $base = $root . '/' . $folder->value;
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
            if ($file->isFile()) {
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
        return new Source($path, $role, Sha256::ofFile($root . '/' . $path) ?? throw UnusableDocumentationSourceException::hashUnavailable($path));
    }

    private function package(string $root): Package
    {
        $content = @file_get_contents($root . '/' . self::MANIFEST);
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
        foreach (self::REQUIRED_FILES as $required) {
            if (! isset($sources[$required])) {
                $issues[] = 'Missing required source: ' . $required;
            }
        }

        if (! PackageName::tryFrom($package->name) instanceof PackageName) {
            $issues[] = 'Missing or invalid Composer package name.';
        }
        if ('' === trim($package->php)) {
            $issues[] = 'Missing Composer PHP constraint.';
        }

        return $issues;
    }
}
