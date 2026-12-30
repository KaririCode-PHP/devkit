<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * How a recorded run compares with the one its scenario expects.
 *
 * @internal
 */
final readonly class AdoptionComparison
{
    /** @param list<string> $mismatches The fields of the run that differ */
    public function __construct(
        public AdoptionScenario $scenario,
        public array $mismatches,
    ) {}

    public function matches(): bool
    {
        return [] === $this->mismatches;
    }
}
