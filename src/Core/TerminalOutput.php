<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * The presentation policy for human-readable CLI output, independent of machine-readable reports.
 *
 * @internal
 */
final class TerminalOutput
{
    /** @param resource $stream */
    public static function colorEnabled($stream): bool
    {
        $noColor = getenv('NO_COLOR');

        return (false === $noColor || '' === $noColor) && stream_isatty($stream);
    }

    /** Text without the control sequences a terminal interprets: colors, cursor movement and the like. */
    public static function plain(string $text): string
    {
        return (string) preg_replace('/\x1b\[[0-9;?]*[ -\/]*[@-~]/', '', $text);
    }

    /** @param resource $stream */
    public static function write($stream, string $text): void
    {
        $output = self::colorEnabled($stream) ? $text : preg_replace('/\x1b\[[0-9;]*m/', '', $text) ?? $text;
        fwrite($stream, $output);
    }
}
