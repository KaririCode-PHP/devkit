<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Experimental integrity check for schema-validated observations.
 * Expected context and artifact bytes must come from a trusted caller.
 * This does not authenticate the producer or evaluate architectural compliance.
 */
final readonly class ObservationIntegrity
{
    /**
     * @param array<string, mixed> $observation
     * @param array<string, mixed> $expected
     * @param array<string, string> $artifacts
     * @return list<string>
     */
    public function verify(array $observation, array $expected, array $artifacts): array
    {
        $errors = [];
        foreach (['requirementId', 'subject', 'verifier', 'execution'] as $field) {
            if (! isset($expected[$field], $observation[$field]) || $expected[$field] !== $observation[$field]) {
                $errors[] = 'context-mismatch:' . $field;
            }
        }

        $entries = $observation['artifacts'] ?? null;
        if (! \is_array($entries) || ! array_is_list($entries)) {
            return [...$errors, 'invalid-artifacts'];
        }

        $seen = [];
        foreach ($entries as $entry) {
            if (! \is_array($entry) || ! \is_string($entry['name'] ?? null) || ! \is_string($entry['sha256'] ?? null)) {
                $errors[] = 'invalid-artifact';

                continue;
            }

            $name = $entry['name'];
            if (isset($seen[$name])) {
                $errors[] = 'duplicate-artifact';

                continue;
            }
            $seen[$name] = true;

            if (! isset($artifacts[$name]) || ! hash_equals(hash('sha256', $artifacts[$name]), $entry['sha256'])) {
                $errors[] = 'artifact-mismatch';
            }
        }

        if (array_diff_key($artifacts, $seen) !== []) {
            $errors[] = 'unexpected-artifact';
        }

        return $errors;
    }
}
