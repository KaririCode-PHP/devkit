<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Aggregates already validated observations for one trusted assessment context.
 * Never converts a passing sample into a proof.
 *
 * @internal
 */
final readonly class ObservationConsistency
{
    /**
     * @param array<string, non-empty-list<ObservationState>> $observations By requirement
     *
     * @return array<string, ObservationState>
     */
    public function summarize(array $observations): array
    {
        return array_map($this->consolidate(...), $observations);
    }

    /**
     * One counterexample decides. Any other disagreement leaves the requirement unknown.
     *
     * @param non-empty-list<ObservationState> $states
     */
    private function consolidate(array $states): ObservationState
    {
        return match (true) {
            \in_array(ObservationState::Disproven, $states, true) => ObservationState::Disproven,
            array_all($states, static fn(ObservationState $state): bool => $states[0] === $state) => $states[0],
            default => ObservationState::Unknown,
        };
    }
}
