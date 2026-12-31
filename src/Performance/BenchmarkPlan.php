<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\ValueObject\PrintableText;
use KaririCode\Devkit\ValueObject\Refusal;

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

    /** The plan restricted to the modes that `--mode` names, separated by commas, each of which the plan has. */
    public function withModes(string $names): self|Refusal
    {
        $selected = [];
        foreach (explode(',', $names) as $name) {
            $mode = RunMode::tryFrom($name);
            if (! $mode instanceof RunMode) {
                return new Refusal('performance.modes: ' . PrintableText::ofIdentifier($name)->text . ' is not plain, opcache or jit.');
            }
            $selected[$name] = $mode;
        }
        foreach ($selected as $name => $mode) {
            if (! \in_array($mode, $this->modes, true)) {
                return new Refusal('--mode: ' . $name . ' is not one of performance.modes.');
            }
        }

        return new self($this->benchmarks, array_values($selected), $this->tolerance, $this->baseline);
    }
}
