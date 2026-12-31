<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * How severe a finding is, as its provider grades it.
 *
 * @internal
 */
enum Severity: string
{
    /** The provider grades no severity, or one that is not of this scale. */
    case Unknown = 'unknown';
    case Info = 'info';
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Critical = 'critical';

    /** The place on the scale, from the lowest grade up; `unknown` is below every grade, because nobody graded it. */
    public function rank(): int
    {
        return match ($this) {
            self::Unknown => 0,
            self::Info => 1,
            self::Low => 2,
            self::Medium => 3,
            self::High => 4,
            self::Critical => 5,
        };
    }
}
