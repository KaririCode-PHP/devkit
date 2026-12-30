<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\InvalidAdoptionScenarioException;
use KaririCode\Devkit\ValueObject\GitRevision;

/**
 * Types the scenario of an adoption exercise, for one of its profiles.
 *
 * @internal
 */
final readonly class AdoptionScenarioReader
{
    /** @param array<string, mixed> $input The decoded scenario document */
    public static function read(array $input, string $profile): AdoptionScenario
    {
        $known = AdoptionProfile::tryFrom($profile);
        if (1 !== ($input['version'] ?? null) || ! $known instanceof AdoptionProfile) {
            throw InvalidAdoptionScenarioException::unsupportedVersionOrProfile();
        }

        return new AdoptionScenario(
            id: self::text($input['id'] ?? null, 'scenario id'),
            revision: self::revision($input['revision'] ?? null),
            entry: self::text($input['entry'] ?? null, 'entry point'),
            profile: $known,
            tasks: self::tasks($input['profiles'] ?? null, $known),
            expected: self::run($input['check'] ?? null),
        );
    }

    /** @return non-empty-list<string> */
    private static function tasks(mixed $value, AdoptionProfile $profile): array
    {
        $profiles = Decoded::map($value);

        return self::filled($profiles[$profile->value] ?? null, 'profile tasks');
    }

    private static function run(mixed $value): AdoptionRun
    {
        $check = Decoded::map($value);

        return new AdoptionRun(
            command: self::filled($check['command'] ?? null, 'check command'),
            exitCode: Decoded::int($check['exit'] ?? null) ?? throw InvalidAdoptionScenarioException::invalidExitStatus(),
            stdout: Decoded::string($check['stdout'] ?? null) ?? throw InvalidAdoptionScenarioException::invalidStdout(),
        );
    }

    /** @return non-empty-list<string> */
    private static function filled(mixed $value, string $field): array
    {
        $strings = Decoded::stringList($value) ?? [];
        if ([] === $strings || \in_array('', $strings, true)) {
            throw InvalidAdoptionScenarioException::invalidList($field);
        }

        return $strings;
    }

    private static function revision(mixed $value): string
    {
        $revision = self::text($value, 'scenario revision');
        if (1 !== preg_match(GitRevision::SHA1_PATTERN, $revision)) {
            throw InvalidAdoptionScenarioException::invalidRevision();
        }

        return $revision;
    }

    private static function text(mixed $value, string $field): string
    {
        if (! \is_string($value) || '' === trim($value)) {
            throw InvalidAdoptionScenarioException::emptyField($field);
        }

        return $value;
    }
}
