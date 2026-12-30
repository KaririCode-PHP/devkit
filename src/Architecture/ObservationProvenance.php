<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Security\ArtifactAttestation;
use KaririCode\Devkit\Security\ControlStatus;
use KaririCode\Devkit\Security\ExpectedBuild;
use KaririCode\Devkit\Security\ReleaseProvenance;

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

    /**
     * @param array{repository: string, revision: string, ref: string, workflow: string} $expected
     */
    public function accepts(string $tool, string $toolDigest, ArtifactAttestation $artifact, array $expected): bool
    {
        $verification = $this->provenance->verify(tool: $tool, toolDigest: $toolDigest, attestation: $artifact, expected: new ExpectedBuild(...$expected));

        return ControlStatus::Passed === $verification->reason->status();
    }
}
