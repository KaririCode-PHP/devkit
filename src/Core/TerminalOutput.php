<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use const E_NOTICE;

/**
 * Writes text for a person, with colours only when the output is a terminal and `NO_COLOR` is not set, and takes them
 * out of a text that goes into a report.
 *
 * @internal
 */
final class TerminalOutput
{
    /** How the notice of fwrite() names a pipe whose reader is gone (EPIPE). */
    private const string BROKEN_PIPE = 'errno=32 ';

    /** @param resource $stream */
    public static function colorEnabled($stream): bool
    {
        $noColor = getenv('NO_COLOR');

        return (false === $noColor || '' === $noColor) && stream_isatty($stream);
    }

    /** Text without the control sequences a terminal interprets: colors, cursor movement and the like. */
    public static function plain(string $text): string
    {
        return Pattern::replace('/\x1b\[[0-9;?]*+[ -\/]*+[@-~]/', '', $text);
    }

    /** @param resource $stream */
    public static function write($stream, string $text): void
    {
        self::send($stream, self::colorEnabled($stream) ? $text : preg_replace('/\x1b\[[0-9;]*m/', '', $text) ?? $text);
    }

    /**
     * Writes bytes as they are. A reader that closed the pipe, as `head` does, has what it wants, so PHP says nothing
     * about the bytes after that; it still tells of any other write that failed.
     *
     * @param resource $stream
     */
    public static function send($stream, string $bytes): void
    {
        set_error_handler(static fn(int $level, string $message): bool => str_contains($message, self::BROKEN_PIPE), E_NOTICE);

        try {
            fwrite($stream, $bytes);
        } finally {
            restore_error_handler();
        }
    }
}
