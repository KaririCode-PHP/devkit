<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Security\ArtifactAttestation;

/**
 * Experimental adapter. The caller must supply a protected, immutable artifact
 * path and a trusted assessment workflow identity, never candidate policy.
 */
final readonly class AttestedAssessment
{
    public function __construct(
        private ObservationProvenance $provenance = new ObservationProvenance(),
        private AssessmentPipeline $pipeline = new AssessmentPipeline(),
    ) {}

    /**
     * @param array<string, bool> $required
     * @param array{repository: string, revision: string, ref: string, workflow: string} $signer
     * @param array<string, mixed> $expected
     * @param array<string, string> $artifacts
     * @return array{verdict: string, rejected: list<string>, incomplete: list<string>, invalidEvidence: int}
     */
    public function evaluate(array $required, string $tool, string $toolDigest, ArtifactAttestation $attestation, array $signer, array $expected, array $artifacts): array
    {
        $bytes = @file_get_contents($attestation->path, false, null, 0, 8_388_609);
        if (false === $bytes || \strlen($bytes) > 8_388_608 || ! hash_equals($attestation->sha256, hash('sha256', $bytes))) {
            return $this->incomplete($required);
        }
        if (! $this->provenance->accepts($tool, $toolDigest, $attestation, $signer)) {
            return $this->incomplete($required);
        }

        return $this->pipeline->evaluate($required, [[
            'bytes' => $bytes,
            'expected' => $expected,
            'artifacts' => $artifacts,
            'trustedDigest' => $attestation->sha256,
        ]]);
    }

    /**
     * @param array<string, bool> $required
     * @return array{verdict: string, rejected: list<string>, incomplete: list<string>, invalidEvidence: int}
     */
    private function incomplete(array $required): array
    {
        return ['verdict' => 'inconclusive', 'rejected' => [], 'incomplete' => array_keys($required), 'invalidEvidence' => 1];
    }
}
