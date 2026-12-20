<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Pure experimental policy evaluator. Inputs must originate from the trusted
 * applicability plan and authenticated, validated observation pipeline.
 */
final readonly class AdmissionEvaluator
{
    /**
     * @param array<string, bool> $required Whether observed evidence is sufficient for each required obligation
     * @param array<string, string> $observations Consolidated authenticated observations
     * @return array{verdict: string, rejected: list<string>, incomplete: list<string>}
     */
    public function evaluate(array $required, array $observations): array
    {
        $rejected = [];
        $incomplete = [];
        foreach ($required as $id => $allowsObservation) {
            $state = $observations[$id] ?? 'unknown';
            if ('disproven' === $state) {
                $rejected[] = $id;
            } elseif ('observed' !== $state || ! $allowsObservation) {
                $incomplete[] = $id;
            }
        }

        foreach (array_diff_key($observations, $required) as $id => $state) {
            $incomplete[] = $id;
        }

        $verdict = match (true) {
            [] !== $rejected => 'rejected',
            [] === $required, [] !== $incomplete => 'inconclusive',
            default => 'admitted',
        };

        return ['verdict' => $verdict, 'rejected' => $rejected, 'incomplete' => $incomplete];
    }
}
