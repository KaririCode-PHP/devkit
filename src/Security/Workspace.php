<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use UnexpectedValueException;

/** Private working directory of one command run, for the files of the tools it starts. */
final readonly class Workspace
{
    /**
     * @param list<string> $subdirectories Created inside the directory, in this order
     * @return string|null Canonical path of a new directory only its owner can enter; null when it cannot be created
     */
    public static function create(string $prefix, array $subdirectories = []): ?string
    {
        $directory = sys_get_temp_dir() . '/' . $prefix . bin2hex(random_bytes(8));
        $canonical = @mkdir($directory, 0o700) ? realpath($directory) : false;
        if (false === $canonical) {
            return null;
        }
        foreach ($subdirectories as $subdirectory) {
            if (! @mkdir($canonical . '/' . $subdirectory, 0o700)) {
                self::remove($canonical);

                return null;
            }
        }

        return $canonical;
    }

    /** Removes the directory and what it holds. A link is removed, never followed. */
    public static function remove(string $directory): void
    {
        if (! is_dir($directory) || is_link($directory)) {
            return;
        }

        try {
            $entries = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($entries as $entry) {
                /** @var SplFileInfo $entry */
                $entry->isDir() && ! $entry->isLink() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
            }
        } catch (UnexpectedValueException) {
            // A directory a tool left unreadable stays behind; it holds working files of the tools, no report.
        }
        @rmdir($directory);
    }
}
