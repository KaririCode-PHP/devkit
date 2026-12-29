<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\SpecificationPerformance;
use KaririCode\Devkit\Exception\InvalidBenchmarkDefinitionException;
use KaririCode\Devkit\Exception\InvalidBenchmarkModeException;
use KaririCode\Devkit\Exception\InvalidBenchmarkPlanException;
use KaririCode\Devkit\Exception\InvalidBenchmarkToleranceException;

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
        PerformanceSettings::checkKeys($settings);

        $entries = Decoded::map($settings['benchmarks'] ?? []) ?? throw InvalidBenchmarkPlanException::expectedNamedBenchmarks();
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
            PerformanceSettings::path($settings, 'instruction_baseline') ?? 'performance-baseline.json',
        );
    }

    /** The plan restricted to some modes, each of which the plan has. */
    public function withModes(string $modes): self
    {
        $selected = self::modes(explode(',', $modes));
        foreach ($selected as $mode) {
            if (! \in_array($mode, $this->modes, true)) {
                throw InvalidBenchmarkModeException::notInPlan($mode);
            }
        }

        return new self($this->benchmarks, $selected, $this->tolerance, $this->baseline);
    }

    private static function benchmark(string $name, mixed $entry, string $root, int $warmup): Benchmark
    {
        $fields = Decoded::map($entry) ?? [];

        try {
            return new Benchmark(
                1 === preg_match(self::NAME, $name) ? $name : throw InvalidBenchmarkDefinitionException::invalidName(),
                self::workload($fields, $root, $warmup),
                self::reference($fields['reference'] ?? null),
            );
        } catch (InvalidArgumentException $failure) {
            throw InvalidBenchmarkPlanException::invalidDefinition($name, $failure);
        }
    }

    /** @param array<string, mixed> $fields */
    private static function workload(array $fields, string $root, int $warmup): Workload
    {
        return new Workload(
            self::script($fields['script'] ?? null, $root) ?? throw InvalidBenchmarkDefinitionException::invalidScript(),
            Decoded::stringList($fields['arguments'] ?? []) ?? throw InvalidBenchmarkDefinitionException::invalidArguments(),
            Decoded::int($fields['warmup'] ?? $warmup) ?? throw InvalidBenchmarkDefinitionException::invalidWarmup(),
        );
    }

    private static function reference(mixed $reference): ?string
    {
        return null === $reference || \is_string($reference) ? $reference : throw InvalidBenchmarkDefinitionException::invalidReference();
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
            throw InvalidBenchmarkPlanException::invalidReference($benchmark->name);
        }
    }

    /** @return list<RunMode> */
    private static function modes(mixed $value): array
    {
        $modes = [];
        foreach (Decoded::stringList($value) ?? [] as $mode) {
            $modes[$mode] = RunMode::tryFrom($mode) ?? throw InvalidBenchmarkModeException::unknown($mode);
        }
        if ([] === $modes) {
            throw InvalidBenchmarkModeException::missing();
        }

        return array_values($modes);
    }

    private static function tolerance(mixed $value, float $ceiling): float
    {
        if ((! \is_float($value) && ! \is_int($value)) || $value <= 0 || $value > $ceiling) {
            throw InvalidBenchmarkToleranceException::outsideAllowedRange($ceiling);
        }

        return (float) $value;
    }
}
