<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Splits a text into its lines, each ended by LF, CRLF or CR, as PHP and CommonMark count them. `\R` in a pattern
 * without the `u` modifier also ends a line at the byte 0x85, which is half of a letter such as `Å` or `х`.
 *
 * @internal
 */
final readonly class TextLines
{
    /** @return non-empty-list<string> */
    public static function of(string $text): array
    {
        return explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
    }
}
