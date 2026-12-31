<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Says how one measured lane compares with the baseline, and what the instruction gate decides about it.
 *
 * @internal
 */
final readonly class LaneComparison
{
    /**
     * @param string         $benchmark The benchmark of the lane; the pass holds its mode
     * @param float|null     $ratio     The instructions over the reference benchmark's, when it has one
     * @param float|int|null $baseline  What the baseline records: the ratio when there is one, the count otherwise; null when it lacks the lane
     * @param float|null     $change    The change from the baseline as a fraction; null when the two cannot be compared
     */
    public function __construct(
        public string $benchmark,
        public SteadyPass $pass,
        public ?float $ratio,
        public float|int|null $baseline,
        public ?float $change,
        public LaneVerdict $verdict,
    ) {}
}
