<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Holds what the performance policy makes of the findings of a scan. It passes when nothing blocks and no entry of the
 * baseline is stale.
 *
 * @internal
 */
final readonly class AuditEvaluation
{
    public bool $passed;

    /**
     * @param list<PerformanceFinding> $blocking      The findings nothing accepts, in canonical order
     * @param int                      $accepted      How many entries of the baseline accept a finding
     * @param list<string>             $staleBaseline The keys of the entries that no finding of a judged file matches
     */
    public function __construct(
        public array $blocking,
        public int $accepted,
        public array $staleBaseline,
    ) {
        $this->passed = [] === $blocking && [] === $staleBaseline;
    }
}
