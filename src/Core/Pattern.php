<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\PatternFailureException;

/**
 * A replacement by regular expression that gives the new text or fails. PCRE gives null when it stops at one of
 * its limits, and an empty text in its place would pass for a result.
 *
 * @internal
 */
final readonly class Pattern
{
    /** @param non-empty-string $pattern */
    public static function replace(string $pattern, string $replacement, string $subject): string
    {
        return preg_replace($pattern, $replacement, $subject) ?? throw PatternFailureException::replacementFailed();
    }
}
