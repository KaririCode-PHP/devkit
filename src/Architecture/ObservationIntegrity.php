<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Compares an observation with the context and the artifacts that its assessment expects. Both must come from a trusted
 * caller. Neither the producer of the observation nor what it says about the architecture is checked here.
 *
 * @internal
 */
final readonly class ObservationIntegrity
{
    /**
     * @param array<string, string> $artifacts Bytes by name
     *
     * @return list<ObservationMismatch> What does not hold; empty when the observation is the expected one
     */
    public function verify(Observation $observation, ObservationContext $expected, array $artifacts): array
    {
        return [...$this->compareContexts($observation->context, $expected), ...$this->verifyArtifacts($observation->artifacts, $artifacts)];
    }

    /** @return list<ObservationMismatch> */
    private function compareContexts(ObservationContext $observed, ObservationContext $expected): array
    {
        return array_values(array_filter([
            $expected->requirementId === $observed->requirementId ? null : ObservationMismatch::Requirement,
            $expected->subject->equals($observed->subject) ? null : ObservationMismatch::Subject,
            $expected->verifier->equals($observed->verifier) ? null : ObservationMismatch::Verifier,
            $expected->execution->equals($observed->execution) ? null : ObservationMismatch::Execution,
        ]));
    }

    /**
     * @param list<ObservedArtifact> $entries
     * @param array<string, string> $artifacts
     * @return list<ObservationMismatch>
     */
    private function verifyArtifacts(array $entries, array $artifacts): array
    {
        $errors = [];
        $seen = [];
        foreach ($entries as $entry) {
            if (isset($seen[$entry->name])) {
                $errors[] = ObservationMismatch::DuplicateArtifact;

                continue;
            }
            $seen[$entry->name] = true;

            if (! $this->matchingBytes($artifacts[$entry->name] ?? null, $entry->sha256)) {
                $errors[] = ObservationMismatch::ArtifactBytes;
            }
        }

        if (array_diff_key($artifacts, $seen) !== []) {
            $errors[] = ObservationMismatch::UnexpectedArtifact;
        }

        return $errors;
    }

    private function matchingBytes(?string $bytes, Sha256 $digest): bool
    {
        return null !== $bytes && $digest->matches($bytes);
    }
}
