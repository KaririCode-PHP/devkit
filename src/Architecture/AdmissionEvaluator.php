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
     * @param array<string, ObservationState> $observations Consolidated authenticated observations
     */
    public function evaluate(array $required, array $observations): AdmissionDecision
    {
        $rejected = [];
        $incomplete = [];
        foreach ($required as $id => $allowsObservation) {
            $state = $observations[$id] ?? ObservationState::Unknown;
            if (ObservationState::Disproven === $state) {
                $rejected[] = $id;
            } elseif (ObservationState::Observed !== $state || ! $allowsObservation) {
                $incomplete[] = $id;
            }
        }
        $incomplete = [...$incomplete, ...array_keys(array_diff_key($observations, $required))];

        $verdict = match (true) {
            [] !== $rejected => AdmissionVerdict::Rejected,
            [] === $required, [] !== $incomplete => AdmissionVerdict::Inconclusive,
            default => AdmissionVerdict::Admitted,
        };

        return new AdmissionDecision($verdict, $rejected, $incomplete);
    }
}
