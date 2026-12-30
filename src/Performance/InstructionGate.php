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
 *
 * @phpstan-type Verdict array{benchmark: string, mode: string, instructions: int, gc_runs: list<int>, ratio: float|null, baseline: float|int|null, change: float|null, verdict: string}
 */
final readonly class InstructionGate
{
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
            $lanes[$lane] = ['instructions' => $pass->instructions, 'ratio' => $this->ratio($lane, $measured)];
        }

        return new InstructionBaseline($phpVersion, $lanes);
    }

    /**
     * @param array<string, SteadyPass> $measured By lane
     *
     * @return array{status: string, lanes: list<Verdict>}
     */
    public function evaluate(array $measured, InstructionBaseline $baseline, string $phpVersion): array
    {
        $verdicts = [];
        foreach ($measured as $lane => $pass) {
            $verdicts[] = $this->verdict($lane, $measured, $baseline, $phpVersion);
        }
        $outcomes = array_column($verdicts, 'verdict');
        $status = match (true) {
            \in_array('undecided', $outcomes, true) => 'incomplete',
            \in_array('regressed', $outcomes, true) => 'failed',
            default => 'passed',
        };

        return ['status' => $status, 'lanes' => $verdicts];
    }

    /** The name of the lane of a benchmark in a mode. */
    public static function lane(Benchmark $benchmark, RunMode $mode): string
    {
        return $benchmark->name . '/' . $mode->value;
    }

    /**
     * @param array<string, SteadyPass> $measured
     *
     * @return Verdict
     */
    private function verdict(string $lane, array $measured, InstructionBaseline $baseline, string $phpVersion): array
    {
        $pass = $measured[$lane];
        $ratio = $this->ratio($lane, $measured);
        $recorded = $baseline->lanes[$lane] ?? null;
        $expected = null === $ratio ? $recorded['instructions'] ?? null : $recorded['ratio'] ?? null;
        $value = $ratio ?? $pass->instructions;
        $comparable = null !== $expected && (null !== $ratio || $baseline->phpVersion === $phpVersion);
        $change = $comparable ? round((float) $value / (float) $expected - 1.0, 6) : null;

        return [
            'benchmark' => explode('/', $lane, 2)[0],
            'mode' => $pass->mode->value,
            'instructions' => $pass->instructions,
            'gc_runs' => [$pass->shorter->record->gcRuns, $pass->longer->record->gcRuns],
            'ratio' => $ratio,
            'baseline' => $expected,
            'change' => $change,
            'verdict' => match (true) {
                null === $change => 'undecided',
                $change > $this->plan->tolerance => 'regressed',
                $change < -$this->plan->tolerance => 'improved',
                default => 'passed',
            },
        ];
    }

    /** @param array<string, SteadyPass> $measured */
    private function ratio(string $lane, array $measured): ?float
    {
        $pass = $measured[$lane];
        $reference = $this->plan->benchmarks[explode('/', $lane, 2)[0]]->reference ?? null;
        $denominator = null === $reference ? null : $measured[$reference . '/' . $pass->mode->value] ?? null;

        return null === $denominator ? null : round($pass->instructions / $denominator->instructions, 6);
    }
}
