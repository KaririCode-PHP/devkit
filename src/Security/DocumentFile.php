<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Reads the documents a command is given, and writes the reports it leaves for its caller.
 *
 * @internal
 */
final readonly class DocumentFile
{
    /** Random bytes in the name of the file that replaces a report. */
    private const int NAME_BYTES = 6;

    /**
     * The bytes of a regular file of at most `$limit` bytes; null when it is missing, unreadable or larger.
     * @param int<0, max> $limit
     */
    public static function read(string $path, int $limit): ?string
    {
        $bytes = is_file($path) ? @file_get_contents($path, false, null, 0, $limit + 1) : false;

        return false === $bytes || \strlen($bytes) > $limit ? null : $bytes;
    }

    /**
     * Whether a document of this size can be read and decoded within the memory limit of this process, when
     * that takes `$factor` times its size. Running over the limit cannot be caught, so it is checked first.
     */
    public static function fits(int $bytes, int $factor): bool
    {
        $configured = \ini_get('memory_limit');
        $limit = \is_string($configured) && '' !== $configured ? ini_parse_quantity($configured) : -1;

        return $limit <= 0 || $bytes * $factor <= $limit - memory_get_usage(true);
    }

    /** Whether the path can receive a report: a file name in an existing directory, not a directory or a symbolic link. */
    public static function writable(string $path): bool
    {
        return ! is_dir($path) && ! is_link($path) && is_dir(\dirname($path));
    }

    /** Replaces the file in one step, so a reader never sees a partial report. */
    public static function write(string $path, string $bytes): DocumentWrite
    {
        $temporary = $path . '.' . bin2hex(random_bytes(self::NAME_BYTES)) . '.tmp';
        if (false === @file_put_contents($temporary, $bytes) || ! @rename($temporary, $path)) {
            @unlink($temporary);

            return DocumentWrite::Failed;
        }

        return DocumentWrite::Done;
    }
}
