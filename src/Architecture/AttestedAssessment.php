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
     * @param list<array{
     *     attestation: ArtifactAttestation,
     *     signer: array{repository: string, revision: string, ref: string, workflow: string},
     *     expected: array<string, mixed>,
     *     artifacts: array<string, string>
     * }> $entries
     * @return array{verdict: string, rejected: list<string>, incomplete: list<string>, invalidEvidence: int}
     */
    public function evaluate(array $required, array $entries, string $tool, string $toolDigest): array
    {
        $evidence = [];
        $invalid = 0;
        foreach ($entries as $entry) {
            $attestation = $entry['attestation'];
            $bytes = $this->readBounded($attestation);
            if (null === $bytes || ! $this->provenance->accepts($tool, $toolDigest, $attestation, $entry['signer'])) {
                ++$invalid;

                continue;
            }
            $evidence[] = [
                'bytes' => $bytes,
                'expected' => $entry['expected'],
                'artifacts' => $entry['artifacts'],
                'trustedDigest' => $attestation->sha256,
            ];
        }

        $result = $this->pipeline->evaluate($required, $evidence);
        $result['invalidEvidence'] += $invalid;
        if (0 !== $invalid && 'admitted' === $result['verdict']) {
            $result['verdict'] = 'inconclusive';
        }

        return $result;
    }

    private function readBounded(ArtifactAttestation $attestation): ?string
    {
        $bytes = @file_get_contents($attestation->path, false, null, 0, 8_388_609);
        if (false === $bytes || \strlen($bytes) > 8_388_608 || ! hash_equals($attestation->sha256, hash('sha256', $bytes))) {
            return null;
        }

        return $bytes;
    }
}
