<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Says whether the run a participant recorded is the one the adoption exercise expects, and which parts of it differ.
 *
 * @internal
 */
final readonly class AdoptionComparison
{
    /** @param list<AdoptionRunField> $mismatches The parts of the run that differ */
    public function __construct(
        public AdoptionScenario $scenario,
        public array $mismatches,
    ) {}

    public function verdict(): AdoptionVerdict
    {
        return [] === $this->mismatches ? AdoptionVerdict::Match : AdoptionVerdict::Mismatch;
    }
}
