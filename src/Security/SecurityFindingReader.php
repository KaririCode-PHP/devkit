<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidSecurityFindingException;

/**
 * Decodes the versioned finding record (schema 1.0) at the interchange boundary.
 *
 * @internal
 */
final class SecurityFindingReader
{
    private const array KEYS = ['category', 'confidence', 'cve', 'cvss_tenths', 'cvss_vector', 'cwe', 'line', 'occurrence', 'provider', 'provider_sha256', 'provider_version', 'rule', 'schema_version', 'severity', 'subject', 'subject_kind'];

    /** @param array<string, mixed> $input A record of an adapter or of an evidence document */
    public static function read(array $input): SecurityFinding
    {
        ksort($input, SORT_STRING);
        if (array_keys($input) !== self::KEYS || '1.0' !== $input['schema_version']) {
            throw InvalidSecurityFindingException::invalidEnvelope();
        }

        return new SecurityFinding(
            provider: self::identity($input['provider']),
            providerVersion: self::identity($input['provider_version']),
            providerSha256: self::origin($input['provider_sha256']),
            category: self::origin($input['category']),
            subjectKind: self::origin($input['subject_kind']),
            subject: \is_string($input['subject']) ? $input['subject'] : throw InvalidSecurityFindingException::invalidSubject(),
            line: self::line($input['line'], $input['subject_kind']),
            rule: self::identity($input['rule']),
            occurrence: self::identity($input['occurrence']),
            severity: self::classification($input['severity']),
            confidence: self::classification($input['confidence']),
            cve: self::identifier($input['cve']),
            cwe: self::identifier($input['cwe']),
            cvssTenths: null === $input['cvss_tenths'] || \is_int($input['cvss_tenths']) ? $input['cvss_tenths'] : throw InvalidSecurityFindingException::invalidCvss(),
            cvssVector: null === $input['cvss_vector'] || \is_string($input['cvss_vector']) ? $input['cvss_vector'] : throw InvalidSecurityFindingException::invalidCvss(),
        );
    }

    private static function identity(mixed $value): string
    {
        return \is_string($value) ? $value : throw InvalidSecurityFindingException::invalidIdentity();
    }

    private static function origin(mixed $value): string
    {
        return \is_string($value) ? $value : throw InvalidSecurityFindingException::invalidOrigin();
    }

    private static function line(mixed $value, mixed $kind): ?int
    {
        if (null === $value || \is_int($value)) {
            return $value;
        }

        throw 'source' === $kind ? InvalidSecurityFindingException::invalidSourceLocation() : InvalidSecurityFindingException::invalidNonSourceSubject();
    }

    private static function classification(mixed $value): string
    {
        return \is_string($value) ? $value : throw InvalidSecurityFindingException::invalidClassification();
    }

    private static function identifier(mixed $value): ?string
    {
        return null === $value || \is_string($value) ? $value : throw InvalidSecurityFindingException::invalidVulnerabilityIdentifier();
    }
}
