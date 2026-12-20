<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Validates the fixed observation 0.1 wire format, not producer authenticity.
 *
 * @phpstan-type ObservationEnvelope array{schemaVersion: string, requirementId: string, subject: array<string, string>, verifier: array<string, string>, execution: array{runId: string, outcome: string, environmentSha256: string, seed?: string}, observation: string, artifacts: list<array{name: string, sha256: string}>}
 * @psalm-type ObservationEnvelope array{schemaVersion: string, requirementId: string, subject: array<string, string>, verifier: array<string, string>, execution: array{runId: string, outcome: string, environmentSha256: string, seed?: string}, observation: string, artifacts: list<array{name: string, sha256: string}>}
 */
final readonly class ObservationSchemaValidator
{
    private const array SHAPES = [
        'root' => ['schemaVersion', 'requirementId', 'subject', 'verifier', 'execution', 'observation', 'artifacts'],
        'subject' => ['repository', 'revision', 'catalogSha256', 'lockSha256'],
        'verifier' => ['id', 'sha256'],
        'execution' => ['runId', 'outcome', 'environmentSha256'],
        'artifact' => ['name', 'sha256'],
    ];

    /**
     * @psalm-assert-if-true ObservationEnvelope $value
     * @phpstan-assert-if-true ObservationEnvelope $value
     */
    public function accepts(mixed $value): bool
    {
        if (! $this->shape($value, 'root') || ! \is_array($value)) {
            return false;
        }

        return '0.1' === $value['schemaVersion']
            && $this->nonempty($value['requirementId'])
            && $this->record($value['subject'], 'subject')
            && $this->record($value['verifier'], 'verifier')
            && $this->record($value['execution'], 'execution')
            && $this->artifacts($value['artifacts'])
            && $this->state($value['observation'], $value['execution'], $value['artifacts']);
    }

    private function shape(mixed $value, string $kind): bool
    {
        if (! \is_array($value)) {
            return false;
        }

        $required = self::SHAPES[$kind];
        $allowed = 'execution' === $kind ? [...$required, 'seed'] : $required;

        return [] === array_diff($required, array_keys($value))
            && [] === array_diff(array_keys($value), $allowed);
    }

    private function nonempty(mixed $value): bool
    {
        return \is_string($value) && '' !== $value;
    }

    private function record(mixed $value, string $kind): bool
    {
        if (! $this->shape($value, $kind) || ! \is_array($value)) {
            return false;
        }

        return array_all($value, fn(mixed $field, int|string $key): bool => $this->validField((string) $key, $field));
    }

    private function validField(string $key, mixed $field): bool
    {
        if (! \is_string($field)) {
            return false;
        }

        return match (true) {
            'revision' === $key => 1 === preg_match('/\\A[a-f0-9]{40}\\z/', $field),
            'sha256' === $key || str_ends_with($key, 'Sha256') => 1 === preg_match('/\\A[a-f0-9]{64}\\z/', $field),
            'seed' === $key => true,
            default => '' !== $field,
        };
    }

    private function artifacts(mixed $value): bool
    {
        if (! \is_array($value) || ! array_is_list($value)) {
            return false;
        }

        return array_all($value, fn(mixed $entry): bool => $this->record($entry, 'artifact'));
    }

    private function state(mixed $state, mixed $execution, mixed $artifacts): bool
    {
        if (! \is_array($execution) || ! \is_array($artifacts)) {
            return false;
        }

        return match ($execution['outcome'] ?? null) {
            'completed' => match ($state) {
                'observed', 'disproven' => [] !== $artifacts,
                'unknown' => true,
                default => false,
            },
            'timeout', 'error' => 'unknown' === $state,
            'unsupported' => 'unsupported' === $state,
            default => false,
        };
    }
}
