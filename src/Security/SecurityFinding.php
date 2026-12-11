<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;

/** Normalized metadata only; never pass raw scanner messages or secret values. */
final readonly class SecurityFinding
{
    /** @param array<string, string|int|null> $record */
    private function __construct(private array $record)
    {
    }

    /** @param array<string, mixed> $input */
    public static function fromArray(array $input): self
    {
        $keys = ['category', 'confidence', 'cve', 'cvss_tenths', 'cvss_vector', 'cwe', 'line', 'occurrence', 'provider', 'provider_sha256', 'provider_version', 'rule', 'schema_version', 'severity', 'subject', 'subject_kind'];
        ksort($input, SORT_STRING);
        if (array_keys($input) !== $keys || '1.0' !== $input['schema_version']) {
            throw new InvalidArgumentException('Invalid finding envelope.');
        }
        self::validateIdentity($input);
        self::validateClassification($input);

        // Mapping copies the values, which detaches any caller-owned PHP reference; every one was validated above.
        return new self(array_map(
            static fn (mixed $value): string|int|null => \is_string($value) || \is_int($value) || null === $value ? $value : throw new InvalidArgumentException('Invalid finding value.'),
            $input,
        ));
    }

    /** @param array<string, mixed> $input */
    private static function validateIdentity(array $input): void
    {
        foreach (['provider', 'provider_version', 'rule', 'occurrence'] as $field) {
            if (! self::matches($input[$field], '/\A[A-Za-z0-9][A-Za-z0-9._:+-]{0,127}\z/')) {
                throw new InvalidArgumentException('Invalid finding identity.');
            }
        }
        if (! self::matches($input['provider_sha256'], '/\A[0-9a-f]{64}\z/')
            || ! \in_array($input['category'], ['sast', 'sca', 'secret', 'configuration', 'infrastructure', 'other'], true)
            || ! \in_array($input['subject_kind'], ['source', 'package', 'control'], true)) {
            throw new InvalidArgumentException('Invalid finding origin.');
        }
        self::validateSubject($input['subject'], $input['subject_kind'], $input['line']);
    }

    /** A source finding names a project file and a line; any other finding names a package or a control, without a line. */
    private static function validateSubject(mixed $subject, mixed $kind, mixed $line): void
    {
        if (! \is_string($subject) || '' === $subject || \strlen($subject) > 1024) {
            throw new InvalidArgumentException('Invalid finding subject.');
        }
        if ('source' === $kind) {
            self::validateSourceLocation($subject, $line);
        } elseif (null !== $line || ! self::matches($subject, '~\A[A-Za-z0-9][A-Za-z0-9._:/@+\~-]{0,1023}\z~D')) {
            throw new InvalidArgumentException('Invalid non-source subject.');
        }
    }

    /** A relative path that stays inside the project, and a line from 1 to the largest 32-bit integer. */
    private static function validateSourceLocation(string $subject, mixed $line): void
    {
        if (! self::matches($subject, '~\A(?:[A-Za-z0-9._+@-]+/)*[A-Za-z0-9._+@-]+\z~')
            || \in_array('.', explode('/', $subject), true) || \in_array('..', explode('/', $subject), true)
            || ! \is_int($line) || $line < 1 || $line > 2_147_483_647) {
            throw new InvalidArgumentException('Invalid source location.');
        }
    }

    /** @param array<string, mixed> $input */
    private static function validateClassification(array $input): void
    {
        if (! \in_array($input['severity'], ['unknown', 'info', 'low', 'medium', 'high', 'critical'], true)
            || ! \in_array($input['confidence'], ['unknown', 'low', 'medium', 'high'], true)) {
            throw new InvalidArgumentException('Invalid finding classification.');
        }
        if (! self::absentOrMatches($input['cwe'], '/\ACWE-[1-9][0-9]{0,8}\z/')
            || ! self::absentOrMatches($input['cve'], '/\ACVE-[0-9]{4}-[0-9]{4,16}\z/')) {
            throw new InvalidArgumentException('Invalid vulnerability identifier.');
        }
        self::validateCvss($input['cvss_tenths'], $input['cvss_vector']);
    }

    /** A score is reported in tenths from 0 to 100, and only together with the vector it was computed from. */
    private static function validateCvss(mixed $score, mixed $vector): void
    {
        if ((null !== $score && (! \is_int($score) || $score < 0 || $score > 100))
            || ! self::absentOrMatches($vector, '~\ACVSS:(?:3\.[01]|4\.0)(?:/[A-Z]{1,4}:[A-Z0-9]{1,4}){1,40}\z~')
            || (null !== $score && null === $vector)) {
            throw new InvalidArgumentException('Invalid reported CVSS metadata.');
        }
    }

    /** @param non-empty-string $pattern */
    private static function matches(mixed $value, string $pattern): bool
    {
        return \is_string($value) && 1 === preg_match($pattern, $value);
    }

    /** @param non-empty-string $pattern */
    private static function absentOrMatches(mixed $value, string $pattern): bool
    {
        return null === $value || self::matches($value, $pattern);
    }

    /** @return array<string, string|int|null> */
    public function toArray(): array
    {
        return $this->record;
    }

    public function canonicalJson(): string
    {
        return json_encode($this->record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** Provider-scoped identity; not proof that two findings are equivalent. */
    public function fingerprint(): string
    {
        $identity = array_intersect_key($this->record, array_flip(['schema_version', 'provider', 'rule', 'category', 'subject_kind', 'subject', 'line', 'occurrence']));

        return hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
}
