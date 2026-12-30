<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * The provenance of a release artifact: the attestation bundle, the tool that verified it and the outcome.
 *
 * @internal
 */
final readonly class ProvenanceEvidence
{
    /**
     * @param string|null $bundleSha256 Null when no attestation bundle was read
     * @param ProvenanceVerification|null $verification Null when no verification was run
     */
    public function __construct(
        public string $toolSha256,
        public ?string $bundleSha256,
        public ?ProvenanceVerification $verification,
    ) {}
}
