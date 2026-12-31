<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Core\CheckOutcome;

/**
 * Decides how `kcode perf:cachegrind` ended, from each measured lane against the baseline. It also names the PHP
 * version behind each side, and the tolerance that separates a change from noise.
 *
 * @internal
 */
final readonly class InstructionOutcome
{
    /** @param list<LaneComparison> $lanes In the order they were measured */
    public function __construct(
        public string $measuredPhpVersion,
        public string $baselinePhpVersion,
        public float $tolerance,
        public array $lanes,
    ) {}

    /** One undecided lane leaves the gate incomplete, even when another regressed. */
    public function status(): CheckOutcome
    {
        return match (true) {
            $this->contains(LaneVerdict::Undecided) => CheckOutcome::Incomplete,
            $this->contains(LaneVerdict::Regressed) => CheckOutcome::Failed,
            default => CheckOutcome::Passed,
        };
    }

    public function contains(LaneVerdict $verdict): bool
    {
        return array_any($this->lanes, static fn(LaneComparison $lane): bool => $verdict === $lane->verdict);
    }
}
