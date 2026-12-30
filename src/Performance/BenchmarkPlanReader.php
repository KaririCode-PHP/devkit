<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\SpecificationPerformance;
use KaririCode\Devkit\Exception\InvalidBenchmarkModeException;
use KaririCode\Devkit\Exception\InvalidBenchmarkPlanException;
use KaririCode\Devkit\Exception\InvalidBenchmarkToleranceException;

/**
 * Reads the plan of the instruction gate from the `performance` entry of devkit.php:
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
 *
 * @internal
 */
final readonly class BenchmarkPlanReader
{
    private const string NAME = '/\A[a-z0-9][a-z0-9._-]{0,63}\z/';

    /**
     * @param array<array-key, mixed>  $settings The `performance` entry, as written
     * @param SpecificationPerformance $standard The defaults and limits of §13.4
     */
    public static function read(array $settings, string $root, SpecificationPerformance $standard): BenchmarkPlan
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

        return new BenchmarkPlan(
            $benchmarks,
            self::modes($settings['modes'] ?? $standard->defaultModes),
            self::tolerance($settings['tolerance'] ?? $standard->tolerance, $standard->toleranceCeiling),
            PerformanceSettings::path($settings, 'instruction_baseline') ?? BenchmarkPlan::DEFAULT_BASELINE,
        );
    }

    private static function benchmark(string $name, mixed $entry, string $root, int $warmup): Benchmark
    {
        $fields = Decoded::map($entry) ?? [];
        $workload = self::workload($fields, $root, $warmup);
        $reference = $fields['reference'] ?? null;
        if (! $workload instanceof Workload || 1 !== preg_match(self::NAME, $name) || (null !== $reference && ! \is_string($reference))) {
            throw InvalidBenchmarkPlanException::invalidDefinition($name);
        }

        return new Benchmark($name, $workload, $reference);
    }

    /**
     * The workload of an entry; null when its script is not a file inside the project, or when its arguments or its
     * warm-up are not in the form a workload takes.
     *
     * @param array<string, mixed> $fields
     */
    private static function workload(array $fields, string $root, int $default): ?Workload
    {
        $arguments = Decoded::stringList($fields['arguments'] ?? []);
        $warmup = Decoded::int($fields['warmup'] ?? $default);
        if (null === $arguments || null === $warmup || ! Workload::allowsWarmup($warmup)) {
            return null;
        }
        $script = self::script($fields['script'] ?? null, $root);

        return null === $script ? null : new Workload($script, $arguments, $warmup);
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
