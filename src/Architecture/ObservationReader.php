<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Reads an observation from its document, whose format is version 0.1. A document with a field too many, too few or out
 * of form is refused whole, and so is a state that the outcome of the execution cannot support. Who produced the
 * document is not checked here.
 *
 * @internal
 */
final class ObservationReader
{
    private const string VERSION = '0.1';

    private const array FIELDS = ['schemaVersion', 'requirementId', 'subject', 'verifier', 'execution', 'observation', 'artifacts'];

    /** @param array<array-key, mixed> $input */
    public static function read(array $input): ?Observation
    {
        if (! self::shaped($input, self::FIELDS) || self::VERSION !== $input['schemaVersion']) {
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
        $subject = self::subject($input['subject']);
        $verifier = self::verifier($input['verifier']);
        $execution = self::execution($input['execution']);
        if ('' === $requirement || ! $subject instanceof ObservationSubject || ! $verifier instanceof ObservationVerifier || ! $execution instanceof ObservationExecution) {
            return null;
        }

        return new ObservationContext($requirement, $subject, $verifier, $execution);
    }

    private static function subject(mixed $value): ?ObservationSubject
    {
        $fields = self::strings($value, ['repository', 'revision', 'catalogSha256', 'lockSha256']);
        $repository = $fields['repository'] ?? '';
        $revision = GitRevision::trySha1($fields['revision'] ?? '');
        $catalog = Sha256::tryFrom($fields['catalogSha256'] ?? '');
        $lock = Sha256::tryFrom($fields['lockSha256'] ?? '');

        return '' !== $repository && $revision instanceof GitRevision && $catalog instanceof Sha256 && $lock instanceof Sha256
            ? new ObservationSubject($repository, $revision, $catalog, $lock)
            : null;
    }

    private static function verifier(mixed $value): ?ObservationVerifier
    {
        $fields = self::strings($value, ['id', 'sha256']);
        $id = $fields['id'] ?? '';
        $digest = Sha256::tryFrom($fields['sha256'] ?? '');

        return '' !== $id && $digest instanceof Sha256 ? new ObservationVerifier($id, $digest) : null;
    }

    private static function execution(mixed $value): ?ObservationExecution
    {
        $fields = self::strings($value, ['runId', 'outcome', 'environmentSha256'], ['seed']);
        $run = $fields['runId'] ?? '';
        $outcome = VerifierOutcome::tryFrom($fields['outcome'] ?? '');
        $environment = Sha256::tryFrom($fields['environmentSha256'] ?? '');

        return '' !== $run && $outcome instanceof VerifierOutcome && $environment instanceof Sha256
            ? new ObservationExecution($run, $outcome, $environment, $fields['seed'] ?? null)
            : null;
    }

    /** @return list<ObservedArtifact>|null */
    private static function artifacts(mixed $entries): ?array
    {
        if (! \is_array($entries) || ! array_is_list($entries)) {
            return null;
        }
        $artifacts = [];
        foreach (array_keys($entries) as $index) {
            $artifact = self::artifact($entries[$index]);
            if (! $artifact instanceof ObservedArtifact) {
                return null;
            }
            $artifacts[] = $artifact;
        }

        return $artifacts;
    }

    private static function artifact(mixed $value): ?ObservedArtifact
    {
        $fields = self::strings($value, ['name', 'sha256']);
        $name = $fields['name'] ?? '';
        $digest = Sha256::tryFrom($fields['sha256'] ?? '');

        return '' !== $name && $digest instanceof Sha256 ? new ObservedArtifact($name, $digest) : null;
    }

    /**
     * An object of these fields only, each a string.
     *
     * @param list<string> $required
     * @param list<string> $optional
     *
     * @return array<string, string>|null
     */
    private static function strings(mixed $value, array $required, array $optional = []): ?array
    {
        $fields = Decoded::stringMap($value);

        return null !== $fields && self::shaped($fields, $required, $optional) ? $fields : null;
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
}
