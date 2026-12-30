<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use UnexpectedValueException;

/**
 * The files a configuration scanner must cover: the root `composer.json`, the GitHub Actions workflows,
 * and every Dockerfile and PHP ini file of the project. Installed dependencies, DevKit working files and
 * Git data are left out. Symbolic links are not followed, so a linked file or directory is outside the scope.
 * The files are listed once, when the scope is created: a tool is given the list its report is checked against.
 *
 * @internal
 */
final readonly class ConfigurationScope
{
    private const int MAX_FILES = 20_000;

    /** Directory names left out wherever they appear. */
    private const array EXCLUDED = ['vendor', 'node_modules', '.git', '.kcode'];

    /**
     * Which files are configuration, by their path relative to the project root. The rules shipped in
     * resources/security/semgrep-config.yaml select the same names: a file listed here that no rule reads
     * would make the scan incomplete.
     */
    private const array SELECTED = [
        '~\Acomposer\.json\z~',
        '~\A\.github/workflows/[^/]+\.ya?ml\z~',
        '~(?:\A|/)(?:Dockerfile|Containerfile)(?:\.[^/]+)?\z~',
        '~(?:\A|/)(?:dockerfile|[^/]+\.[Dd]ockerfile)\z~',
        '~(?:\A|/)[^/]+\.ini\z~',
    ];

    /** @var list<string>|string The files, or the reason the scope is refused */
    private array|string $found;

    /** @param string $root Canonical path of the project root */
    public function __construct(string $root)
    {
        $this->found = $this->scan($root);
    }

    /** Fixed, printable reason the scope cannot be established; null when it can. */
    public function refusal(): ?string
    {
        return \is_string($this->found) ? $this->found : null;
    }

    /** @return list<string> Paths relative to the project root, in byte order; empty when the scope is refused */
    public function files(): array
    {
        return \is_array($this->found) ? $this->found : [];
    }

    /** @return list<string>|string */
    private function scan(string $root): array|string
    {
        if (! is_dir($root) || realpath($root) !== $root) {
            return 'The project root is missing or is not a canonical directory.';
        }

        try {
            $files = $this->select($root);
        } catch (UnexpectedValueException) {
            return 'A project directory cannot be read.';
        }
        if (\is_string($files)) {
            return $files;
        }
        if ([] === $files) {
            return 'No configuration file was found in the project.';
        }
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * The configuration files under the root, in the order they are found.
     * @return list<string>|string The files, or the reason the scope is refused
     * @throws UnexpectedValueException When a directory cannot be read
     */
    private function select(string $root): array|string
    {
        $tree = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::CURRENT_AS_FILEINFO | FilesystemIterator::SKIP_DOTS),
            $this->traversed(...),
        );
        $entries = new RecursiveIteratorIterator($tree);
        $files = [];
        foreach ($entries as $entry) {
            if (! $entry instanceof SplFileInfo) {
                return 'A project directory cannot be read.';
            }
            $path = substr($entry->getPathname(), \strlen($root) + 1);
            if (! $entry->isFile() || ! $this->selects($path)) {
                continue;
            }
            // A name is given to the tool as an argument and kept as the subject of a finding.
            if (1 !== preg_match('~\A(?:[A-Za-z0-9._+@-]+/)*[A-Za-z0-9._+@-]+\z~', $path) || str_starts_with($path, '-')) {
                return 'A configuration file has a name outside the characters A-Z a-z 0-9 . _ + @ - or starts with a hyphen.';
            }
            $files[] = $path;
            if (\count($files) > self::MAX_FILES) {
                return 'The project holds more than 20000 configuration files.';
            }
        }

        return $files;
    }

    /** Whether the walk enters or lists an entry: never a symbolic link, nor a directory left out by its name. */
    private function traversed(mixed $entry): bool
    {
        return $entry instanceof SplFileInfo && ! $entry->isLink()
            && (! $entry->isDir() || ! \in_array($entry->getFilename(), self::EXCLUDED, true));
    }

    private function selects(string $path): bool
    {
        return array_any(self::SELECTED, fn(string $pattern): bool => 1 === preg_match($pattern, $path));
    }
}
