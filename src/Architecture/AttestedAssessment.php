<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\ValueObject\Sha256;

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
            $digest = Sha256::tryFrom($attestation->sha256);
            $bytes = $digest instanceof Sha256 ? $this->readBounded($attestation->path, $digest) : null;
            if ($digest instanceof Sha256 && null !== $bytes && $this->provenance->accepts(verifier: $verifier, artifact: $attestation, expected: $entry->signer)) {
                $evidence[] = new DeliveredObservation(
                    bytes: $bytes,
                    trustedDigest: $digest,
                    expected: $entry->expected,
                    artifacts: $entry->artifacts,
                );
            }
        }

        return $this->pipeline->evaluate($required, $evidence)->withInvalidEvidence(\count($entries) - \count($evidence));
    }

    /** The bytes of an observation; null when it cannot be read, is too large or does not have this digest. */
    private function readBounded(string $path, Sha256 $digest): ?string
    {
        $bytes = DocumentFile::read($path, AssessmentPipeline::MAX_OBSERVATION_BYTES);

        return null !== $bytes && $digest->matches($bytes) ? $bytes : null;
    }
}
