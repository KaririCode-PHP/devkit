<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Decides `kcode perf:cachegrind`: per lane, the measured value against the baseline's, where the
 * value is the instruction count, or its ratio to the reference benchmark's when the benchmark has
 * one. A value above the baseline's by more than the tolerance is a regression (exit 1); a lane the
 * baseline lacks, or an absolute count measured on another PHP version than the baseline's, cannot
 * be decided (exit 2). A value below the baseline's by more than the tolerance passes and says that
 * `--update-baseline` would record it.
 *
 * @internal
 */
final readonly class InstructionGate
{
    /** The decimal places of a ratio and of a change. */
    private const int PRECISION = 6;

    public function __construct(private BenchmarkPlan $plan) {}

    /**
     * The values of the measured lanes, as a baseline records them.
     *
     * @param array<string, SteadyPass> $measured By lane
     */
    public function baseline(array $measured, string $phpVersion): InstructionBaseline
    {
        $lanes = [];
        foreach ($measured as $lane => $pass) {
            $lanes[$lane] = new BaselineLane($pass->instructions, $this->ratio($lane, $measured));
        }

        return new InstructionBaseline($phpVersion, $lanes);
    }

    /** @param array<string, SteadyPass> $measured By lane */
    public function evaluate(array $measured, InstructionBaseline $baseline, string $phpVersion): InstructionOutcome
    {
        $lanes = [];
        foreach (array_keys($measured) as $lane) {
            $lanes[] = $this->compare($lane, $measured, $baseline, $phpVersion);
        }

        return new InstructionOutcome($phpVersion, $baseline->phpVersion, $this->plan->tolerance, $lanes);
    }

    /** The name of the lane of a benchmark in a mode. */
    public static function lane(Benchmark $benchmark, RunMode $mode): string
    {
        return $benchmark->name . '/' . $mode->value;
    }

    /** @param array<string, SteadyPass> $measured */
    private function compare(string $lane, array $measured, InstructionBaseline $baseline, string $phpVersion): LaneComparison
    {
        $pass = $measured[$lane];
        $ratio = $this->ratio($lane, $measured);
        $recorded = $baseline->lanes[$lane] ?? null;
        $expected = null === $ratio ? $recorded?->instructions : $recorded?->ratio;
        $comparable = null !== $expected && (null !== $ratio || $baseline->phpVersion === $phpVersion);
        $change = $comparable ? round((float) ($ratio ?? $pass->instructions) / (float) $expected - 1.0, self::PRECISION) : null;

        return new LaneComparison(
            benchmark: explode('/', $lane, 2)[0],
            pass: $pass,
            ratio: $ratio,
            baseline: $expected,
            change: $change,
            verdict: $this->verdict($change),
        );
    }

    /** @param float|null $change Null when the lane cannot be compared */
    private function verdict(?float $change): LaneVerdict
    {
        return match (true) {
            null === $change => LaneVerdict::Undecided,
            $change > $this->plan->tolerance => LaneVerdict::Regressed,
            $change < -$this->plan->tolerance => LaneVerdict::Improved,
            default => LaneVerdict::Passed,
        };
    }

    /** @param array<string, SteadyPass> $measured */
    private function ratio(string $lane, array $measured): ?float
    {
        $pass = $measured[$lane];
        $reference = $this->plan->benchmarks[explode('/', $lane, 2)[0]]->reference ?? null;
        $denominator = null === $reference ? null : $measured[$reference . '/' . $pass->mode->value] ?? null;

        return null === $denominator ? null : round($pass->instructions / $denominator->instructions, self::PRECISION);
    }
}
