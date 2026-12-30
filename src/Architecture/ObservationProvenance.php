<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Security\ArtifactAttestation;
use KaririCode\Devkit\Security\ControlStatus;
use KaririCode\Devkit\Security\ExpectedBuild;
use KaririCode\Devkit\Security\ReleaseProvenance;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Experimental adapter for an observation emitted by a trusted assessment workflow.
 * The expected signer and revision must be selected outside the candidate checkout.
 * A valid attestation alone does not establish the correctness of the observation.
 *
 * @internal
 */
final readonly class ObservationProvenance
{
    public function __construct(
        private ReleaseProvenance $provenance = new ReleaseProvenance(),
    ) {}

    public function accepts(PinnedVerifier $verifier, ArtifactAttestation $artifact, ExpectedBuild $expected): bool
    {
        $verification = $this->provenance->verify(tool: $verifier->path, toolDigest: Sha256::from($verifier->sha256), attestation: $artifact, expected: $expected);

        return ControlStatus::Passed === $verification->reason->status();
    }
}
