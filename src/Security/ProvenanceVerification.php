<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What the verification of an attestation came to.
 *
 * @internal
 */
final readonly class ProvenanceVerification
{
    /** @param AttestedBuild|null $attested Null when no attestation verified */
    public function __construct(
        public ReleaseReason $reason,
        public ?AttestedBuild $attested = null,
    ) {}
}
