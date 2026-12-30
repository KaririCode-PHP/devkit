<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Decides whether a candidate is admitted, from the obligations of the plan and the state observed for each. The plan
 * must be a trusted one, and the observations must have been authenticated and validated already.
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
