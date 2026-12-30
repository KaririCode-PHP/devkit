<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidSecurityFindingException;

/**
 * Normalized metadata only; never pass raw scanner messages or secret values.
 *
 * @internal
 */
final readonly class SecurityFinding
{
    public function __construct(
        public string $provider,
        public string $providerVersion,
        public string $providerSha256,
        public string $category,
        public string $subjectKind,
        public string $subject,
        public ?int $line,
        public string $rule,
        public string $occurrence,
        public string $severity,
        public string $confidence,
        public ?string $cve,
        public ?string $cwe,
        public ?int $cvssTenths,
        public ?string $cvssVector,
    ) {
        $this->validateIdentity();
        $this->validateSubject();
        $this->validateClassification();
    }

    /** Provider-scoped identity; not proof that two findings are equivalent. */
    public function fingerprint(): string
    {
        // The key order is part of the published fingerprint.
        return hash('sha256', json_encode([
            'category' => $this->category, 'line' => $this->line, 'occurrence' => $this->occurrence,
            'provider' => $this->provider, 'rule' => $this->rule, 'schema_version' => '1.0',
            'subject' => $this->subject, 'subject_kind' => $this->subjectKind,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private function validateIdentity(): void
    {
        foreach ([$this->provider, $this->providerVersion, $this->rule, $this->occurrence] as $value) {
            if (1 !== preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:+-]{0,127}\z/', $value)) {
                throw InvalidSecurityFindingException::invalidIdentity();
            }
        }
        if (1 !== preg_match('/\A[0-9a-f]{64}\z/', $this->providerSha256)
            || ! \in_array($this->category, ['sast', 'sca', 'secret', 'configuration', 'infrastructure', 'other'], true)
            || ! \in_array($this->subjectKind, ['source', 'package', 'control'], true)) {
            throw InvalidSecurityFindingException::invalidOrigin();
        }
    }

    /** A source finding names a project file and a line; any other finding names a package or a control, without a line. */
    private function validateSubject(): void
    {
        if ('' === $this->subject || \strlen($this->subject) > 1024) {
            throw InvalidSecurityFindingException::invalidSubject();
        }
        if ('source' === $this->subjectKind) {
            $this->validateSourceLocation();
        } elseif (null !== $this->line || 1 !== preg_match('~\A[A-Za-z0-9][A-Za-z0-9._:/@+\~-]{0,1023}\z~D', $this->subject)) {
            throw InvalidSecurityFindingException::invalidNonSourceSubject();
        }
    }

    /** A relative path that stays inside the project, and a line from 1 to the largest 32-bit integer. */
    private function validateSourceLocation(): void
    {
        if (1 !== preg_match('~\A(?:[A-Za-z0-9._+@-]+/)*[A-Za-z0-9._+@-]+\z~', $this->subject)
            || [] !== array_intersect(explode('/', $this->subject), ['.', '..'])
            || null === $this->line || $this->line < 1 || $this->line > 2_147_483_647) {
            throw InvalidSecurityFindingException::invalidSourceLocation();
        }
    }

    private function validateClassification(): void
    {
        if (! \in_array($this->severity, ['unknown', 'info', 'low', 'medium', 'high', 'critical'], true)
            || ! \in_array($this->confidence, ['unknown', 'low', 'medium', 'high'], true)) {
            throw InvalidSecurityFindingException::invalidClassification();
        }
        if (! self::absentOrMatches($this->cwe, '/\ACWE-[1-9][0-9]{0,8}\z/')
            || ! self::absentOrMatches($this->cve, '/\ACVE-[0-9]{4}-[0-9]{4,16}\z/')) {
            throw InvalidSecurityFindingException::invalidVulnerabilityIdentifier();
        }
        $this->validateCvss();
    }

    /** A score is reported in tenths from 0 to 100, and only together with the vector it was computed from. */
    private function validateCvss(): void
    {
        if ((null !== $this->cvssTenths && ($this->cvssTenths < 0 || $this->cvssTenths > 100 || null === $this->cvssVector))
            || ! self::absentOrMatches($this->cvssVector, '~\ACVSS:(?:3\.[01]|4\.0)(?:/[A-Z]{1,4}:[A-Z0-9]{1,4}){1,40}\z~')) {
            throw InvalidSecurityFindingException::invalidCvss();
        }
    }

    /** @param non-empty-string $pattern */
    private static function absentOrMatches(?string $value, string $pattern): bool
    {
        return null === $value || 1 === preg_match($pattern, $value);
    }
}
