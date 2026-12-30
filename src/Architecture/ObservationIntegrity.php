<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Experimental integrity check for schema-validated observations.
 * Expected context and artifact bytes must come from a trusted caller.
 * This does not authenticate the producer or evaluate architectural compliance.
 *
 * @internal
 */
final readonly class ObservationIntegrity
{
    /**
     * @param array<string, string> $artifacts Bytes by name
     *
     * @return list<string> What does not hold; empty when the observation is the expected one
     */
    public function verify(Observation $observation, ObservationContext $expected, array $artifacts): array
    {
        $observed = $observation->context;
        $matches = [
            'requirementId' => $expected->requirementId === $observed->requirementId,
            'subject' => $this->same($expected->subject, $observed->subject),
            'verifier' => $this->same($expected->verifier, $observed->verifier),
            'execution' => $this->same($expected->execution, $observed->execution),
        ];
        $errors = array_map(static fn(string $field): string => 'context-mismatch:' . $field, array_keys($matches, false, true));

        return [...$errors, ...$this->verifyArtifacts($observation->artifacts, $artifacts)];
    }

    /**
     * @param list<ObservedArtifact> $entries
     * @param array<string, string> $artifacts
     * @return list<string>
     */
    private function verifyArtifacts(array $entries, array $artifacts): array
    {
        $errors = [];
        $seen = [];
        foreach ($entries as $entry) {
            if (isset($seen[$entry->name])) {
                $errors[] = 'duplicate-artifact';

                continue;
            }
            $seen[$entry->name] = true;

            if (! $this->matchingBytes($artifacts[$entry->name] ?? null, $entry->sha256)) {
                $errors[] = 'artifact-mismatch';
            }
        }

        if (array_diff_key($artifacts, $seen) !== []) {
            $errors[] = 'unexpected-artifact';
        }

        return $errors;
    }

    private function matchingBytes(?string $bytes, string $digest): bool
    {
        return null !== $bytes && hash_equals(hash('sha256', $bytes), $digest);
    }

    /** Field by field and strictly: `==` takes two different numeric texts for the same one. */
    private function same(object $expected, object $observed): bool
    {
        return get_object_vars($expected) === get_object_vars($observed);
    }
}
