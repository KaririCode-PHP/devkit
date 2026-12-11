<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\SpecificationPerformance;

/**
 * The part of the `performance` entry of devkit.php that `kcode perf:cachegrind` reads:
 *
 *     'performance' => [
 *         'benchmarks' => [
 *             'parse' => ['script' => 'benchmarks/parse.php', 'arguments' => ['tests/corpus'], 'warmup' => 1],
 *             'parse-vs-baseline' => ['script' => 'benchmarks/parse.php', 'arguments' => ['--other'], 'reference' => 'parse'],
 *         ],
 *         'modes' => ['opcache', 'jit'],
 *         'tolerance' => 0.01,
 *         'instruction_baseline' => 'performance-baseline.json',
 *     ],
 *
 * A script path is relative to the project root and stays inside it. What a component leaves out comes
 * from the bundled specification (§13.4): its default modes, tolerance and warm-up, and the tolerance
 * a component may set at most.
 */
final readonly class BenchmarkPlan
{
    private const string NAME = '/\A[a-z0-9][a-z0-9._-]{0,63}\z/';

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
     * @param array<array-key, mixed>  $settings The `performance` entry, as written
     * @param SpecificationPerformance $standard The defaults and limits of §13.4
     */
    public static function fromArray(array $settings, string $root, SpecificationPerformance $standard): self
    {
        PerformancePolicy::checkKeys($settings);

        $entries = Decoded::map($settings['benchmarks'] ?? []) ?? throw new InvalidArgumentException('performance.benchmarks: expected benchmarks by name.');
        $benchmarks = [];
        foreach (array_keys($entries) as $name) {
            $benchmarks[$name] = self::benchmark($name, $entries[$name], $root, $standard->warmup);
        }
        foreach ($benchmarks as $benchmark) {
            self::checkReference($benchmark, $benchmarks);
        }

        return new self(
            $benchmarks,
            self::modes($settings['modes'] ?? $standard->defaultModes),
            self::tolerance($settings['tolerance'] ?? $standard->tolerance, $standard->toleranceCeiling),
            PerformancePolicy::path($settings, 'instruction_baseline') ?? 'performance-baseline.json',
        );
    }

    /** The plan restricted to some modes, each of which the plan has. */
    public function withModes(string $modes): self
    {
        $selected = self::modes(explode(',', $modes));
        foreach ($selected as $mode) {
            if (! \in_array($mode, $this->modes, true)) {
                throw new InvalidArgumentException('--mode: ' . $mode->value . ' is not one of performance.modes.');
            }
        }

        return new self($this->benchmarks, $selected, $this->tolerance, $this->baseline);
    }

    private static function benchmark(string $name, mixed $entry, string $root, int $warmup): Benchmark
    {
        $fields = Decoded::map($entry) ?? [];

        try {
            return new Benchmark(
                1 === preg_match(self::NAME, $name) ? $name : throw new InvalidArgumentException(),
                self::workload($fields, $root, $warmup),
                self::reference($fields['reference'] ?? null),
            );
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException('performance.benchmarks.' . $name . ': expected a lower-case name and a script inside the project, with optional arguments (strings), warmup (0 to 100) and reference (a benchmark name).');
        }
    }

    /** @param array<string, mixed> $fields */
    private static function workload(array $fields, string $root, int $warmup): Workload
    {
        return new Workload(
            self::script($fields['script'] ?? null, $root) ?? throw new InvalidArgumentException(),
            Decoded::stringList($fields['arguments'] ?? []) ?? throw new InvalidArgumentException(),
            Decoded::int($fields['warmup'] ?? $warmup) ?? throw new InvalidArgumentException(),
        );
    }

    private static function reference(mixed $reference): ?string
    {
        return null === $reference || \is_string($reference) ? $reference : throw new InvalidArgumentException();
    }

    /** The real path of a script inside the project root; null for anything else. */
    private static function script(mixed $script, string $root): ?string
    {
        $path = \is_string($script) && '' !== $script ? realpath($root . '/' . $script) : false;

        return false !== $path && is_file($path) && str_starts_with($path, $root . '/') ? $path : null;
    }

    /** @param array<string, Benchmark> $benchmarks */
    private static function checkReference(Benchmark $benchmark, array $benchmarks): void
    {
        if (null === $benchmark->reference) {
            return;
        }
        $reference = $benchmarks[$benchmark->reference] ?? null;
        if (null === $reference || $reference === $benchmark || null !== $reference->reference) {
            throw new InvalidArgumentException('performance.benchmarks.' . $benchmark->name . ': the reference must be another benchmark that has no reference itself.');
        }
    }

    /** @return list<RunMode> */
    private static function modes(mixed $value): array
    {
        $modes = [];
        foreach (Decoded::stringList($value) ?? [] as $mode) {
            $modes[$mode] = RunMode::tryFrom($mode) ?? throw new InvalidArgumentException('performance.modes: ' . $mode . ' is not plain, opcache or jit.');
        }
        if ([] === $modes) {
            throw new InvalidArgumentException('performance.modes: expected a non-empty list of plain, opcache and jit.');
        }

        return array_values($modes);
    }

    private static function tolerance(mixed $value, float $ceiling): float
    {
        if ((! \is_float($value) && ! \is_int($value)) || $value <= 0 || $value > $ceiling) {
            throw new InvalidArgumentException(\sprintf('performance.tolerance: expected a fraction above 0 and at most %s.', $ceiling));
        }

        return (float) $value;
    }
}
