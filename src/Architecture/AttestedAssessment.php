<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Security\ArtifactAttestation;
use KaririCode\Devkit\Security\DocumentFile;

/**
 * Experimental adapter. The caller must supply a protected, immutable artifact
 * path and a trusted assessment workflow identity, never candidate policy.
 *
 * @internal
 */
final readonly class AttestedAssessment
{
    public function __construct(
        private ObservationProvenance $provenance = new ObservationProvenance(),
        private AssessmentPipeline $pipeline = new AssessmentPipeline(),
    ) {}

    /**
     * @param array<string, bool>       $required Whether observed evidence is enough, by obligation
     * @param list<AttestedObservation> $entries
     */
    public function evaluate(array $required, array $entries, PinnedVerifier $verifier): AdmissionDecision
    {
        $evidence = [];
        foreach ($entries as $entry) {
            $attestation = $entry->attestation;
            $bytes = $this->readBounded($attestation);
            if (null !== $bytes && $this->provenance->accepts(verifier: $verifier, artifact: $attestation, expected: $entry->signer)) {
                $evidence[] = new DeliveredObservation(
                    bytes: $bytes,
                    trustedDigest: $attestation->sha256,
                    expected: $entry->expected,
                    artifacts: $entry->artifacts,
                );
            }
        }

        return $this->pipeline->evaluate($required, $evidence)->withInvalidEvidence(\count($entries) - \count($evidence));
    }

    private function readBounded(ArtifactAttestation $attestation): ?string
    {
        $bytes = DocumentFile::read($attestation->path, AssessmentPipeline::MAX_OBSERVATION_BYTES);
        if (null === $bytes || ! hash_equals($attestation->sha256, hash('sha256', $bytes))) {
            return null;
        }

        return $bytes;
    }
}
