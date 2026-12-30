<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * An attestation whose signature the GitHub CLI verified: who signed it, and what its statement is about.
 *
 * @internal
 */
final readonly class VerifiedAttestation
{
    /**
     * @param string $predicate Type of the statement
     * @param list<string> $subjects SHA-256 of each file the statement names
     */
    public function __construct(
        public SigningCertificate $certificate,
        public string $predicate,
        public array $subjects,
    ) {}
}
