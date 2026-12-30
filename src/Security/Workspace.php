<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\DirectoryTree;

/**
 * Private working directory of one command run, for the files of the tools it starts.
 *
 * @internal
 */
final readonly class Workspace
{
    /**
     * @param list<string> $subdirectories Created inside the directory, in this order
     * @param string|null  $parent         Where to create it; the system's temporary directory when null
     * @return string|null Canonical path of a new directory only its owner can enter; null when it cannot be created
     */
    public static function create(string $prefix, array $subdirectories = [], ?string $parent = null): ?string
    {
        $directory = ($parent ?? sys_get_temp_dir()) . '/' . $prefix . bin2hex(random_bytes(8));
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

        // A directory a tool left unreadable stays behind; it holds working files of the tools, no report.
        @DirectoryTree::remove($directory);
    }
}
