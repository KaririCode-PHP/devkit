<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Aggregates already validated observations for one trusted assessment context.
 * Never converts a passing sample into a proof.
 */
final readonly class ObservationConsistency
{
    /**
     * @param list<array{requirementId: string, observation: string}> $observations
     * @return array<string, string>
     */
    public function summarize(array $observations): array
    {
        $results = [];
        foreach ($observations as $entry) {
            $id = $entry['requirementId'];
            $state = $entry['observation'];
            $previous = $results[$id] ?? 'unknown';
            $results[$id] = match (true) {
                $previous === 'disproven', $state === 'disproven' => 'disproven',
                $previous === 'unknown', $state === 'unknown' => $previous === 'unknown' ? $state : $previous,
                $previous === $state => $state,
                default => 'unknown',
            };
        }

        return $results;
    }
}
