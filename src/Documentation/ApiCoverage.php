<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * How much of the API of a project has a docblock, and the minimum it was held to, if any.
 *
 * @internal
 */
final readonly class ApiCoverage
{
    /** The share of the candidates that is documented, rounded to two places; null without a candidate. */
    public ?float $percentage;

    /**
     * @param list<MissingPhpDoc> $missing
     * @param list<string> $issues
     */
    public function __construct(
        public int $candidates,
        public int $documented,
        public ?CoverageMinimum $minimum,
        public array $missing,
        public array $issues,
    ) {
        $this->percentage = 0 === $candidates ? null : round(100.0 * (float) $documented / (float) $candidates, 2);
    }
}
