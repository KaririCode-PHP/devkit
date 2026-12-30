<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Exception\InvalidBenchmarkModeException;

/**
 * Tells `kcode perf:cachegrind` what to measure and how to judge it: the benchmarks, the modes each runs in, the
 * tolerance and the committed baseline.
 *
 * @internal
 */
final readonly class BenchmarkPlan
{
    /** The file of the instruction baseline when devkit.php names none. */
    public const string DEFAULT_BASELINE = 'performance-baseline.json';

    /**
     * @param array<string, Benchmark> $benchmarks By name
     * @param list<RunMode>            $modes
     */
    public function __construct(
        public array $benchmarks,
        public array $modes,
        public float $tolerance,
        public string $baseline = self::DEFAULT_BASELINE,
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
