<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Core\Decoded;

/**
 * Decodes the fixed observation 0.1 wire format, not producer authenticity. A document with a field too many, too few
 * or out of form is refused whole, and so is a state that the outcome of the execution cannot support.
 *
 * @internal
 */
final class ObservationReader
{
    private const array FIELDS = ['schemaVersion', 'requirementId', 'subject', 'verifier', 'execution', 'observation', 'artifacts'];

    /** @param array<array-key, mixed> $input */
    public static function read(array $input): ?Observation
    {
        if (! self::shaped($input, self::FIELDS) || '0.1' !== $input['schemaVersion']) {
            return null;
        }
        $context = self::context($input);
        $state = ObservationState::tryFrom(Decoded::string($input['observation']) ?? '');
        $artifacts = self::artifacts($input['artifacts']);
        if (! $context instanceof ObservationContext || ! $state instanceof ObservationState || null === $artifacts) {
            return null;
        }

        return $context->execution->outcome->supports($state, withArtifacts: [] !== $artifacts) ? new Observation($context, $state, $artifacts) : null;
    }

    /** @param array<array-key, mixed> $input */
    private static function context(array $input): ?ObservationContext
    {
        $requirement = Decoded::string($input['requirementId']) ?? '';
        $subject = self::strings($input['subject'], ['repository', 'revision', 'catalogSha256', 'lockSha256']);
        $verifier = self::strings($input['verifier'], ['id', 'sha256']);
        $execution = self::execution($input['execution']);
        if ('' === $requirement || null === $subject || null === $verifier || ! $execution instanceof ObservationExecution) {
            return null;
        }

        return new ObservationContext(
            $requirement,
            new ObservationSubject($subject['repository'], $subject['revision'], $subject['catalogSha256'], $subject['lockSha256']),
            new ObservationVerifier($verifier['id'], $verifier['sha256']),
            $execution,
        );
    }

    private static function execution(mixed $value): ?ObservationExecution
    {
        $fields = self::strings($value, ['runId', 'outcome', 'environmentSha256'], ['seed']);
        $outcome = VerifierOutcome::tryFrom($fields['outcome'] ?? '');

        return null === $fields || ! $outcome instanceof VerifierOutcome ? null : new ObservationExecution($fields['runId'], $outcome, $fields['environmentSha256'], $fields['seed'] ?? null);
    }

    /** @return list<ObservedArtifact>|null */
    private static function artifacts(mixed $entries): ?array
    {
        if (! \is_array($entries) || ! array_is_list($entries)) {
            return null;
        }
        $artifacts = [];
        foreach (array_keys($entries) as $index) {
            $fields = self::strings($entries[$index], ['name', 'sha256']);
            if (null === $fields) {
                return null;
            }
            $artifacts[] = new ObservedArtifact($fields['name'], $fields['sha256']);
        }

        return $artifacts;
    }

    /**
     * An object of these fields only, each a string in the form its name asks for.
     *
     * @param list<string> $required
     * @param list<string> $optional
     *
     * @return array<string, string>|null
     */
    private static function strings(mixed $value, array $required, array $optional = []): ?array
    {
        $fields = Decoded::stringMap($value);

        return null !== $fields && self::shaped($fields, $required, $optional) && array_all($fields, self::hasItsForm(...)) ? $fields : null;
    }

    /**
     * @param array<array-key, mixed> $value
     * @param list<string>            $required
     * @param list<string>            $optional
     */
    private static function shaped(array $value, array $required, array $optional = []): bool
    {
        $fields = array_keys($value);

        return [] === array_diff($required, $fields) && [] === array_diff($fields, $required, $optional);
    }

    private static function hasItsForm(string $value, string $field): bool
    {
        return match (true) {
            'revision' === $field => 1 === preg_match('/\\A[a-f0-9]{40}\\z/', $value),
            'sha256' === $field || str_ends_with($field, 'Sha256') => 1 === preg_match('/\\A[a-f0-9]{64}\\z/', $value),
            'seed' === $field => true,
            default => '' !== $value,
        };
    }
}
