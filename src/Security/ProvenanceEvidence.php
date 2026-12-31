<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * The provenance of a release artifact: the attestation bundle, the tool that verified it and the outcome.
 *
 * @internal
 */
final readonly class ProvenanceEvidence
{
    /**
     * @param Sha256|null $bundleSha256 Null when no attestation bundle was read
     * @param ProvenanceVerification|null $verification Null when no verification was run
     */
    public function __construct(
        public Sha256 $toolSha256,
        public ?Sha256 $bundleSha256,
        public ?ProvenanceVerification $verification,
    ) {}
}
