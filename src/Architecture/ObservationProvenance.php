<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Security\ArtifactAttestation;
use KaririCode\Devkit\Security\ControlStatus;
use KaririCode\Devkit\Security\ExpectedBuild;
use KaririCode\Devkit\Security\ReleaseProvenance;

/**
 * Says whether an observation comes from the assessment workflow that has to have signed it, by its GitHub attestation.
 * The expected signer and revision must be selected outside the candidate checkout. A valid attestation does not say
 * that the observation is right.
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
        $verification = $this->provenance->verify(tool: $verifier->path, toolDigest: $verifier->sha256->digits, attestation: $artifact, expected: $expected);

        return ControlStatus::Passed === $verification->reason->status();
    }
}
