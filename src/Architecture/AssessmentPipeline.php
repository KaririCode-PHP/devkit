<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Core\Decoded;

/**
 * Experimental assessment over bytes delivered by a trusted evidence transport.
 * The transport must authenticate the exact bytes and bind the expected context.
 * This class is not itself a provenance verifier or a release gate.
 *
 * @internal
 */
final readonly class AssessmentPipeline
{
    /** The largest observation that is read: 8 MiB. */
    public const int MAX_OBSERVATION_BYTES = 8_388_608;

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 32;

    public function __construct(
        private ObservationIntegrity $integrity = new ObservationIntegrity(),
        private ObservationConsistency $consistency = new ObservationConsistency(),
        private AdmissionEvaluator $admission = new AdmissionEvaluator(),
    ) {}

    /**
     * @param array<string, bool>        $required Whether observed evidence is enough, by obligation
     * @param list<DeliveredObservation> $evidence
     */
    public function evaluate(array $required, array $evidence): AdmissionDecision
    {
        $states = [];
        $invalid = 0;
        $runs = [];
        foreach ($evidence as $entry) {
            $observation = $this->decode($entry->bytes, $entry->trustedDigest);
            if (! $observation instanceof Observation || [] !== $this->integrity->verify(observation: $observation, expected: $entry->expected, artifacts: $entry->artifacts)) {
                ++$invalid;

                continue;
            }
            $id = $observation->context->requirementId;
            $run = $observation->context->execution->runId;
            if (isset($runs[$id][$run])) {
                ++$invalid;
            }
            $runs[$id][$run] = true;

            // Keep an authenticated counterexample even when its run is duplicated.
            $states[$id][] = $observation->state;
        }

        return $this->admission->evaluate($required, $this->consistency->summarize($states))->withInvalidEvidence($invalid);
    }

    private function decode(string $bytes, string $trustedDigest): ?Observation
    {
        if (\strlen($bytes) > self::MAX_OBSERVATION_BYTES || ! hash_equals($trustedDigest, hash('sha256', $bytes))) {
            return null;
        }

        return ObservationReader::read(Decoded::array(json_decode($bytes, true, self::MAX_DEPTH)) ?? []);
    }
}
