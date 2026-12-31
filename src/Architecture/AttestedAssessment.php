<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Security\ArtifactAttestation;
use KaririCode\Devkit\Security\DocumentFile;

/**
 * Assesses observations that arrive as attested files: only the bytes that match their digest and that the expected
 * workflow signed go on to the decision, and the rest counts as invalid evidence. The caller must supply protected,
 * immutable paths and the identity of a trusted workflow, never a policy of the candidate.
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

    /** The bytes of an observation; null when it cannot be read, is too large or does not have its digest. */
    private function readBounded(ArtifactAttestation $attestation): ?string
    {
        $bytes = DocumentFile::read($attestation->path, AssessmentPipeline::MAX_OBSERVATION_BYTES);

        return null !== $bytes && $attestation->sha256->matches($bytes) ? $bytes : null;
    }
}
