<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Exception\InvalidBenchmarkModeException;

/**
 * Immutable resolved instruction-measurement plan.
 *
 * @internal
 */
final readonly class BenchmarkPlan
{
    /**
     * @param array<string, Benchmark> $benchmarks By name
     * @param list<RunMode>            $modes
     */
    public function __construct(
        public array $benchmarks,
        public array $modes,
        public float $tolerance,
        public string $baseline = 'performance-baseline.json',
    ) {}

    /**
     * The plan restricted to typed modes, each of which the plan has.
     *
     * @param list<RunMode> $modes
     */
    public function withModes(array $modes): self
    {
        if ([] === $modes) {
            throw InvalidBenchmarkModeException::missing();
        }
        $selected = [];
        foreach ($modes as $mode) {
            if (! \in_array($mode, $this->modes, true)) {
                throw InvalidBenchmarkModeException::notInPlan($mode);
            }
            $selected[$mode->value] = $mode;
        }

        return new self($this->benchmarks, array_values($selected), $this->tolerance, $this->baseline);
    }
}
