<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidSecurityFindingException;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Decodes the versioned finding record (schema 1.0) at the interchange boundary.
 *
 * @internal
 */
final class SecurityFindingReader
{
    private const array KEYS = ['category', 'confidence', 'cve', 'cvss_tenths', 'cvss_vector', 'cwe', 'line', 'occurrence', 'provider', 'provider_sha256', 'provider_version', 'rule', 'schema_version', 'severity', 'subject', 'subject_kind'];

    /** @param array<string, mixed> $input A record of an evidence document */
    public static function read(array $input): SecurityFinding
    {
        ksort($input, SORT_STRING);
        if (array_keys($input) !== self::KEYS || SecurityFindingRecord::VERSION !== $input['schema_version']) {
            throw InvalidSecurityFindingException::invalidEnvelope();
        }

        return new SecurityFinding(
            provider: self::identity($input['provider']),
            providerVersion: self::identity($input['provider_version']),
            providerSha256: Sha256::tryFrom(self::origin($input['provider_sha256'])) ?? throw InvalidSecurityFindingException::invalidOrigin(),
            category: FindingCategory::tryFrom(self::origin($input['category'])) ?? throw InvalidSecurityFindingException::invalidOrigin(),
            subjectKind: SubjectKind::tryFrom(self::origin($input['subject_kind'])) ?? throw InvalidSecurityFindingException::invalidOrigin(),
            subject: \is_string($input['subject']) ? $input['subject'] : throw InvalidSecurityFindingException::invalidSubject(),
            line: self::line($input['line'], $input['subject_kind']),
            rule: self::identity($input['rule']),
            occurrence: self::identity($input['occurrence']),
            classification: new FindingClassification(
                severity: Severity::tryFrom(self::grade($input['severity'])) ?? throw InvalidSecurityFindingException::invalidClassification(),
                confidence: Confidence::tryFrom(self::grade($input['confidence'])) ?? throw InvalidSecurityFindingException::invalidClassification(),
                cve: self::cve($input['cve']),
                cwe: self::cwe($input['cwe']),
                cvss: self::cvss($input['cvss_vector'], $input['cvss_tenths']),
            ),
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

        throw SubjectKind::Source->value === $kind ? InvalidSecurityFindingException::invalidSourceLocation() : InvalidSecurityFindingException::invalidNonSourceSubject();
    }

    private static function grade(mixed $value): string
    {
        return \is_string($value) ? $value : throw InvalidSecurityFindingException::invalidClassification();
    }

    private static function cve(mixed $value): ?CveId
    {
        if (null === $value) {
            return null;
        }

        return CveId::tryFrom(\is_string($value) ? $value : '') ?? throw InvalidSecurityFindingException::invalidVulnerabilityIdentifier();
    }

    private static function cwe(mixed $value): ?CweId
    {
        if (null === $value) {
            return null;
        }

        return CweId::tryFrom(\is_string($value) ? $value : '') ?? throw InvalidSecurityFindingException::invalidVulnerabilityIdentifier();
    }

    private static function cvss(mixed $vector, mixed $tenths): ?CvssRating
    {
        if (null === $vector && null === $tenths) {
            return null;
        }

        return \is_string($vector) && (null === $tenths || \is_int($tenths)) ? new CvssRating($vector, $tenths) : throw InvalidSecurityFindingException::invalidCvss();
    }
}
