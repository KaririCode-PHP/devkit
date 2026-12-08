<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/** Input documents a command is handed and report files it writes for its caller. */
final readonly class DocumentFile
{
    /**
     * The bytes of a regular file of at most `$limit` bytes; null when it is missing, unreadable or larger.
     * @param int<0, max> $limit
     */
    public static function read(string $path, int $limit): ?string
    {
        $bytes = is_file($path) ? @file_get_contents($path, false, null, 0, $limit + 1) : false;

        return false === $bytes || \strlen($bytes) > $limit ? null : $bytes;
    }

    /** Whether the path can receive a report: a file name in an existing directory, not a directory or a symbolic link. */
    public static function writable(string $path): bool
    {
        return ! is_dir($path) && ! is_link($path) && is_dir(\dirname($path));
    }

    /** Replaces the file in one step, so a reader never sees a partial report. */
    public static function write(string $path, string $bytes): bool
    {
        $temporary = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (false === @file_put_contents($temporary, $bytes) || ! @rename($temporary, $path)) {
            @unlink($temporary);

            return false;
        }

        return true;
    }
}
