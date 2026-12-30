<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\DigestFormat;
use KaririCode\Devkit\Exception\InvalidSecurityFindingException;

/**
 * Normalized metadata only; never pass raw scanner messages or secret values.
 *
 * @internal
 */
final readonly class SecurityFinding
{
    /** The longest subject a finding names. */
    public const int MAX_SUBJECT_BYTES = 1024;

    /** The largest 32-bit integer. */
    private const int MAX_LINE = 2_147_483_647;

    /** @param int|null $line The line of a source finding; no other subject has one */
    public function __construct(
        public string $provider,
        public string $providerVersion,
        public string $providerSha256,
        public FindingCategory $category,
        public SubjectKind $subjectKind,
        public string $subject,
        public ?int $line,
        public string $rule,
        public string $occurrence,
        public FindingClassification $classification,
    ) {
        $this->validateIdentity();
        $this->validateSubject();
    }

    /** Provider-scoped identity; not proof that two findings are equivalent. */
    public function fingerprint(): string
    {
        // The key order is part of the published fingerprint.
        return hash('sha256', json_encode([
            'category' => $this->category->value, 'line' => $this->line, 'occurrence' => $this->occurrence,
            'provider' => $this->provider, 'rule' => $this->rule, 'schema_version' => '1.0',
            'subject' => $this->subject, 'subject_kind' => $this->subjectKind->value,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /** The finding in one line, built from normalized fields only. */
    public function description(): string
    {
        // Only a source finding has a line.
        $where = null === $this->line
            ? \sprintf('%s %s', $this->subjectKind->value, $this->subject)
            : $this->subject . ':' . $this->line;
        $facts = 'severity ' . $this->classification->severity->value;
        foreach ([$this->classification->cwe, $this->classification->cve] as $identifier) {
            $facts .= null === $identifier ? '' : ', ' . $identifier;
        }

        return \sprintf('%s: %s in %s (%s)', $this->provider, $this->rule, $where, $facts);
    }

    /** The same observation of the same provider, judged another way. */
    public function withClassification(FindingCategory $category, FindingClassification $classification): self
    {
        return new self(
            provider: $this->provider,
            providerVersion: $this->providerVersion,
            providerSha256: $this->providerSha256,
            category: $category,
            subjectKind: $this->subjectKind,
            subject: $this->subject,
            line: $this->line,
            rule: $this->rule,
            occurrence: $this->occurrence,
            classification: $classification,
        );
    }

    private function validateIdentity(): void
    {
        foreach ([$this->provider, $this->providerVersion, $this->rule, $this->occurrence] as $value) {
            if (1 !== preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:+-]{0,127}\z/', $value)) {
                throw InvalidSecurityFindingException::invalidIdentity();
            }
        }
        if (1 !== preg_match(DigestFormat::SHA256, $this->providerSha256)) {
            throw InvalidSecurityFindingException::invalidOrigin();
        }
    }

    /** A source finding names a project file and a line; any other finding names a package or a control, without a line. */
    private function validateSubject(): void
    {
        if ('' === $this->subject || \strlen($this->subject) > self::MAX_SUBJECT_BYTES) {
            throw InvalidSecurityFindingException::invalidSubject();
        }
        if (SubjectKind::Source === $this->subjectKind) {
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
            || null === $this->line || $this->line < 1 || $this->line > self::MAX_LINE) {
            throw InvalidSecurityFindingException::invalidSourceLocation();
        }
    }
}
