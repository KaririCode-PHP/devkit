<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\DevkitDirectoryNotWritableException;
use KaririCode\Devkit\Exception\UnreadableProjectFileException;

/**
 * Reads and changes the files of a project, or refuses with the path of the one it cannot read or change: a file that
 * was not read never passes for an empty one, a change that was not made is never reported as made, and no warning of
 * PHP, which names a line of kcode, goes before the refusal.
 *
 * @internal
 *
 * @since 1.16.1
 */
final class ProjectFiles
{
    /** Read and enter for everyone, write for the owner. */
    private const int DIRECTORY_MODE = 0o755;

    /** How a warning of PHP ends when the system refused the access (EACCES). */
    private const string DENIED = 'Permission denied';

    /**
     * Whether there is such a file. A directory on the way that this user may not search hides the answer, so the path is
     * refused and does not pass for absent.
     */
    public static function exists(string $path): bool
    {
        if (is_file($path)) {
            return true;
        }
        // Nothing is opened: the call fails for every path that is no file, and its warning says why.
        $isRefused = false === @readlink($path . '/.') && str_ends_with(error_get_last()['message'] ?? '', self::DENIED);

        return $isRefused ? throw UnreadableProjectFileException::atPath($path) : false;
    }

    public static function read(string $path): string
    {
        $content = @file_get_contents($path);

        return false === $content ? throw UnreadableProjectFileException::atPath($path) : $content;
    }

    /** @param int $flags The flags of file_put_contents(), such as FILE_APPEND */
    public static function write(string $path, string $content, int $flags = 0): void
    {
        self::confirm(false !== @file_put_contents($path, $content, $flags), $path);
    }

    public static function copy(string $from, string $to): void
    {
        self::write($to, self::read($from));
    }

    /** Creates the directory and those above it; one that exists stays as it is. */
    public static function makeDirectory(string $path): void
    {
        self::confirm(is_dir($path) || @mkdir($path, self::DIRECTORY_MODE, true) || is_dir($path), $path);
    }

    /** Removes a file, or a link without following it. */
    public static function removeFile(string $path): void
    {
        self::confirm(@unlink($path), $path);
    }

    /**
     * Removes a directory and what it holds; a link in it is not followed. A path that is a link itself, such as a
     * build directory that the user keeps elsewhere, stays and leads to an empty directory.
     */
    public static function removeDirectory(string $path): void
    {
        DirectoryTree::remove($path);
        self::confirm(is_link($path) ? ['.', '..'] === @scandir($path) : ! file_exists($path), $path);
    }

    private static function confirm(bool $changed, string $path): void
    {
        if (! $changed) {
            throw DevkitDirectoryNotWritableException::atPath($path);
        }
    }
}
