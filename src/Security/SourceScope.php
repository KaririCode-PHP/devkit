<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use FilesystemIterator;
use KaririCode\Devkit\ValueObject\Refusal;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use UnexpectedValueException;

/**
 * The files a source scanner must cover: every `*.php` file under the project's declared source directories.
 * Symbolic links are not followed, so a linked file or directory is outside the scope.
 *
 * @internal
 */
final readonly class SourceScope
{
    private const int MAX_FILES = 20_000;

    /** @param list<string> $directories Source directories relative to the project root */
    public function __construct(public string $root, public array $directories) {}

    /** Fixed, printable reason the scope cannot be established; null when it can. */
    public function refusal(): ?string
    {
        $found = $this->scan();

        return $found instanceof Refusal ? $found->reason : null;
    }

    /** @return list<string> Paths relative to the project root, in byte order; empty when the scope is refused */
    public function files(): array
    {
        $found = $this->scan();

        return \is_array($found) ? $found : [];
    }

    /** @return list<string>|Refusal */
    private function scan(): array|Refusal
    {
        if ([] === $this->directories) {
            return new Refusal('The project declares no source directory.');
        }
        $files = [];
        foreach ($this->directories as $directory) {
            $refusal = $this->add($directory, $files);
            if (null !== $refusal) {
                return new Refusal($refusal);
            }
        }
        if ([] === $files) {
            return new Refusal('No PHP file was found in the declared source directories.');
        }
        $files = array_map(strval(...), array_keys($files));
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * Adds the PHP files of one declared directory to those found so far.
     * @param array<array-key, true> $files Found files, by path relative to the project root
     * @return string|null The reason the scope is refused; null when the files were added
     */
    private function add(string $directory, array &$files): ?string
    {
        $path = $this->root . '/' . $directory;
        if (! $this->usable($directory, $path)) {
            return 'A declared source directory is missing, is a symbolic link or has an unsupported name.';
        }

        try {
            $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
            foreach ($entries as $entry) {
                if (! $entry instanceof SplFileInfo) {
                    return 'A declared source directory cannot be read.';
                }
                if ($entry->isLink() || ! $entry->isFile() || 'php' !== $entry->getExtension()) {
                    continue;
                }
                $files[substr($entry->getPathname(), \strlen($this->root) + 1)] = true;
                if (\count($files) > self::MAX_FILES) {
                    return 'The declared source directories hold more than 20000 PHP files.';
                }
            }
        } catch (UnexpectedValueException) {
            return 'A declared source directory cannot be read.';
        }

        return null;
    }

    /** Whether the name is a relative path that does not read as an option, of a directory that is not a symbolic link. */
    private function usable(string $directory, string $path): bool
    {
        // A name is also given to tools as an argument: it must not read as an option.
        return 1 === preg_match('~\A(?:[A-Za-z0-9._+@-]+/)*[A-Za-z0-9._+@-]+\z~', $directory) && ! str_starts_with($directory, '-')
            && [] === array_intersect(['.', '..'], explode('/', $directory))
            && is_dir($path) && realpath($path) === $path;
    }
}
