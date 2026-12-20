<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use JsonException;

/**
 * Experimental assessment over bytes delivered by a trusted evidence transport.
 * The transport must authenticate the exact bytes and bind the expected context.
 * This class is not itself a provenance verifier or a release gate.
 *
 * @phpstan-import-type ObservationEnvelope from ObservationSchemaValidator
 * @psalm-import-type ObservationEnvelope from ObservationSchemaValidator
 */
final readonly class AssessmentPipeline
{
    public function __construct(
        private ObservationSchemaValidator $schema = new ObservationSchemaValidator(),
        private ObservationIntegrity $integrity = new ObservationIntegrity(),
        private ObservationConsistency $consistency = new ObservationConsistency(),
        private AdmissionEvaluator $admission = new AdmissionEvaluator(),
    ) {}

    /**
     * @param array<string, bool> $required
     * @param list<array{bytes: string, expected: array<string, mixed>, artifacts: array<string, string>, trustedDigest: string}> $evidence
     * @return array{verdict: string, rejected: list<string>, incomplete: list<string>, invalidEvidence: int}
     */
    public function evaluate(array $required, array $evidence): array
    {
        $accepted = [];
        $invalid = 0;
        $runs = [];
        foreach ($evidence as $entry) {
            $observation = $this->decode($entry['bytes'], $entry['trustedDigest']);
            if (null === $observation || [] !== $this->integrity->verify($observation, $entry['expected'], $entry['artifacts'])) {
                ++$invalid;

                continue;
            }
            $id = $observation['requirementId'];
            $state = $observation['observation'];
            $run = $observation['execution']['runId'];
            if (isset($runs[$id][$run])) {
                ++$invalid;
            }
            $runs[$id][$run] = true;

            // Keep an authenticated counterexample even when its run is duplicated.
            $accepted[] = ['requirementId' => $id, 'observation' => $state];
        }

        $result = $this->admission->evaluate($required, $this->consistency->summarize($accepted));
        if (0 !== $invalid && 'admitted' === $result['verdict']) {
            $result['verdict'] = 'inconclusive';
        }

        return [...$result, 'invalidEvidence' => $invalid];
    }

    /** @return ObservationEnvelope|null */
    private function decode(string $bytes, string $trustedDigest): ?array
    {
        if (\strlen($bytes) > 8_388_608 || ! hash_equals($trustedDigest, hash('sha256', $bytes))) {
            return null;
        }

        try {
            /** @var mixed $decoded Untrusted JSON until the shape validator accepts it. */
            $decoded = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return $this->schema->accepts($decoded) ? $decoded : null;
    }
}
