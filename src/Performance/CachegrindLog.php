<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/** Extracts one complete instruction summary from the separate Valgrind commentary. */
final readonly class CachegrindLog
{
    public const int MAX_BYTES = 65_536;

    public static function instructions(string $bytes): ?int
    {
        if (\strlen($bytes) > self::MAX_BYTES || ! str_ends_with($bytes, "\n")
            || 1 !== preg_match_all('/^==[0-9]+==[ \t]+I[ \t]+refs:[^\r\n]*$/m', $bytes, $lines)
            || 1 !== preg_match('/\A==[0-9]+==[ \t]+I[ \t]+refs:[ \t]+([1-9][0-9]*|[1-9][0-9]{0,2}(?:,[0-9]{3})+)[ \t]*\z/', $lines[0][0], $match)) {
            return null;
        }
        $count = filter_var(str_replace(',', '', $match[1]), FILTER_VALIDATE_INT);

        return false === $count ? null : $count;
    }
}
