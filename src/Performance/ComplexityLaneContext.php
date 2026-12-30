<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use InvalidArgumentException;
use KaririCode\Devkit\Core\ProjectContext;
use KaririCode\Devkit\Core\Specification;

/**
 * Exact performance-plan identity handed to both architectural and PHPStan complexity checks.
 *
 * @internal
 */
final class ComplexityLaneContext
{
    public static function document(ProjectContext $context): string
    {
        try {
            $plan = BenchmarkPlanReader::read($context->performance, $context->projectRoot, Specification::bundled()->performance);
            $lanes = [];
            foreach ($plan->benchmarks as $benchmark) {
                foreach ($plan->modes as $mode) {
                    $lanes[] = InstructionGate::lane($benchmark, $mode);
                }
            }
            $document = ['lanes' => $lanes, 'problem' => null, 'legacy' => self::legacy($plan, $context)];
        } catch (InvalidArgumentException $exception) {
            $document = ['lanes' => [], 'problem' => $exception->getMessage(), 'legacy' => null];
        }

        return json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** @return array<string, mixed>|null */
    private static function legacy(BenchmarkPlan $plan, ProjectContext $context): ?array
    {
        $benchmark = $plan->benchmarks['parser-nikic'] ?? null;
        if (null === $benchmark) {
            return null;
        }

        return [
            'script' => $context->relativize($benchmark->workload->script),
            'arguments' => $benchmark->workload->arguments,
            'warmup' => $benchmark->workload->warmup,
            'reference' => $benchmark->reference,
            'baseline' => $plan->baseline,
            'tolerance' => $plan->tolerance,
        ];
    }
}
