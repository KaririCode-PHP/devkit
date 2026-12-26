<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/** Reads an unambiguous instruction count from one Cachegrind transcript. */
final readonly class CachegrindSummary
{
    public static function instructions(string $stderr): ?int
    {
        $headerCount = preg_match_all('/^==([1-9][0-9]*)==[ \t]+Cachegrind,[^\r\n]*\r?$/m', $stderr, $headers, PREG_OFFSET_CAPTURE);
        $summaryCount = preg_match_all('/^[^\r\n]*\bI[ \t]+refs:[^\r\n]*\r?$/m', $stderr, $summaries, PREG_OFFSET_CAPTURE);

        if (1 !== $headerCount || 1 !== $summaryCount) {
            return null;
        }

        [$line, $offset] = $summaries[0][0];
        if ($offset <= $headers[0][0][1]) {
            return null;
        }

        if (1 !== preg_match('/\A==([1-9][0-9]*)==[ \t]+I[ \t]+refs:[ \t]+([1-9][0-9]*|[1-9][0-9]{0,2}(?:,[0-9]{3})+)[ \t]*\r?\z/', $line, $match)) {
            return null;
        }

        if ($headers[1][0][0] !== $match[1]) {
            return null;
        }

        $count = filter_var(str_replace(',', '', $match[2]), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return \is_int($count) ? $count : null;
    }
}
