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
    /** The share of the candidates that is documented; null without a candidate. */
    public ?Percentage $percentage;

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
        $this->percentage = Percentage::of($documented, $candidates);
    }
}
