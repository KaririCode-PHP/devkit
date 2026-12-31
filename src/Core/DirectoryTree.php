<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use const DIRECTORY_SEPARATOR;

/**
 * Removes a directory and what it holds, depth first. A link is removed, never followed, so a link that points out of
 * the tree leaves its target untouched. What the system does not let go of stays, with the directories above it. A
 * directory that is given by a link is emptied, and the link stays.
 *
 * @internal
 */
final class DirectoryTree
{
    public static function remove(string $directory): void
    {
        foreach (self::children($directory) as $path) {
            if (is_dir($path) && ! is_link($path)) {
                self::remove($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($directory);
    }

    /** @return list<string> The paths of the entries of the directory; none when it cannot be read */
    private static function children(string $directory): array
    {
        $names = @scandir($directory);

        return false === $names ? [] : array_map(
            static fn(string $name): string => $directory . DIRECTORY_SEPARATOR . $name,
            array_values(array_diff($names, ['.', '..'])),
        );
    }
}
