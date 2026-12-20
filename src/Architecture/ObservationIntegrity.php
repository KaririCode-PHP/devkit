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
            if (! isset($expected[$field], $observation[$field]) || ! $this->sameContextValue($expected[$field], $observation[$field])) {
                $errors[] = 'context-mismatch:' . $field;
            }
        }

        return [...$errors, ...$this->verifyArtifacts($observation['artifacts'] ?? null, $artifacts)];
    }

    /**
     * @param array<string, string> $artifacts
     * @return list<string>
     */
    private function verifyArtifacts(mixed $entries, array $artifacts): array
    {
        if (! \is_array($entries) || ! array_is_list($entries)) {
            return ['invalid-artifacts'];
        }

        $errors = [];
        $seen = [];
        /** @var mixed $entry The observation may come from an unvalidated caller. */
        foreach ($entries as $entry) {
            $identity = $this->artifactIdentity($entry);
            if (null === $identity) {
                $errors[] = 'invalid-artifact';

                continue;
            }
            $name = $identity['name'];
            if (isset($seen[$name])) {
                $errors[] = 'duplicate-artifact';

                continue;
            }
            $seen[$name] = true;

            if (! $this->matchingBytes($artifacts[$name] ?? null, $identity['sha256'])) {
                $errors[] = 'artifact-mismatch';
            }
        }

        if (array_diff_key($artifacts, $seen) !== []) {
            $errors[] = 'unexpected-artifact';
        }

        return $errors;
    }

    /** @return array{name: string, sha256: string}|null */
    private function artifactIdentity(mixed $entry): ?array
    {
        if (! \is_array($entry) || ! \is_string($entry['name'] ?? null) || ! \is_string($entry['sha256'] ?? null)) {
            return null;
        }

        /** @var array{name: string, sha256: string} $entry The two fields were checked above. */
        return ['name' => $entry['name'], 'sha256' => $entry['sha256']];
    }

    private function matchingBytes(?string $bytes, string $digest): bool
    {
        return null !== $bytes && hash_equals(hash('sha256', $bytes), $digest);
    }

    // JSON objects have no member order. Compare both keys and values strictly.
    private function sameContextValue(mixed $expected, mixed $observed): bool
    {
        if (\is_array($expected) && \is_array($observed)) {
            ksort($expected, SORT_STRING);
            ksort($observed, SORT_STRING);
        }

        return $expected === $observed;
    }
}
