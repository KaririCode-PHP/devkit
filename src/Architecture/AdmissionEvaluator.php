<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Pure experimental policy evaluator. Inputs must originate from the trusted
 * applicability plan and authenticated, validated observation pipeline.
 *
 * @internal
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

    /**
     * Invalid input at any boundary prevents admission. It must never hide a counterexample.
     *
     * @param array{verdict: string, rejected: list<string>, incomplete: list<string>, invalidEvidence?: int} $result
     * @return array{verdict: string, rejected: list<string>, incomplete: list<string>, invalidEvidence: int}
     */
    public static function accountForInvalidEvidence(array $result, int $invalid): array
    {
        $result['invalidEvidence'] = ($result['invalidEvidence'] ?? 0) + $invalid;
        if (0 !== $result['invalidEvidence'] && 'admitted' === $result['verdict']) {
            $result['verdict'] = 'inconclusive';
        }

        return $result;
    }
}
