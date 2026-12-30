<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The share of a whole that a coverage found, in percent and rounded to two places.
 *
 * @internal
 */
final readonly class Percentage
{
    private const float WHOLE = 100.0;

    /** The decimal places that a document publishes. */
    private const int PRECISION = 2;

    private function __construct(public float $value) {}

    /** The share of the part; null when the whole is empty. */
    public static function of(int $part, int $whole): ?self
    {
        return 0 === $whole ? null : new self(round(self::WHOLE * (float) $part / (float) $whole, self::PRECISION));
    }
}
