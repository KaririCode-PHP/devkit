<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Core\ProjectContext;

/**
 * Writes the plan of the instruction gate as the document the complexity checks read: the lanes that a baseline entry
 * may name as its hot path, and the exact workload of the benchmark that the legacy entries rest on.
 *
 * @internal
 */
final class ComplexityLanesRecord
{
    /** The benchmark that the legacy entries of a complexity baseline rest on. */
    private const string LEGACY_BENCHMARK = 'parser-nikic';

    /** @return array<string, mixed> */
    public static function fields(BenchmarkPlan $plan, ProjectContext $context): array
    {
        $lanes = [];
        foreach ($plan->benchmarks as $benchmark) {
            foreach ($plan->modes as $mode) {
                $lanes[] = InstructionGate::lane($benchmark, $mode);
            }
        }

        return ['lanes' => $lanes, 'problem' => null, 'legacy' => self::legacy($plan, $context)];
    }

    /**
     * The document of a project whose plan is refused: it offers no lane and says why.
     *
     * @return array<string, mixed>
     */
    public static function refused(string $problem): array
    {
        return ['lanes' => [], 'problem' => $problem, 'legacy' => null];
    }

    /** @return array<string, mixed>|null */
    private static function legacy(BenchmarkPlan $plan, ProjectContext $context): ?array
    {
        $benchmark = $plan->benchmarks[self::LEGACY_BENCHMARK] ?? null;

        return null === $benchmark ? null : [
            'script' => $context->relativize($benchmark->workload->script),
            'arguments' => $benchmark->workload->arguments,
            'warmup' => $benchmark->workload->warmup,
            'reference' => $benchmark->reference,
            'baseline' => $plan->baseline,
            'tolerance' => $plan->tolerance,
        ];
    }
}
