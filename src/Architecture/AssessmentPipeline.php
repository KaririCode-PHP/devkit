<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use JsonException;

/**
 * Experimental assessment over bytes delivered by a trusted evidence transport.
 * The transport must authenticate the exact bytes and bind the expected context.
 * This class is not itself a provenance verifier or a release gate.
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
        foreach ($evidence as $entry) {
            $observation = $this->decode($entry['bytes'], $entry['trustedDigest']);
            if (null === $observation || [] !== $this->integrity->verify($observation, $entry['expected'], $entry['artifacts'])) {
                ++$invalid;

                continue;
            }
            $id = $observation['requirementId'] ?? null;
            $state = $observation['observation'] ?? null;
            if (! \is_string($id) || ! \is_string($state)) {
                ++$invalid;

                continue;
            }
            $accepted[] = ['requirementId' => $id, 'observation' => $state];
        }

        $result = $this->admission->evaluate($required, $this->consistency->summarize($accepted));
        if (0 !== $invalid && 'admitted' === $result['verdict']) {
            $result['verdict'] = 'inconclusive';
        }

        return [...$result, 'invalidEvidence' => $invalid];
    }

    /** @return array<string, mixed>|null */
    private function decode(string $bytes, string $trustedDigest): ?array
    {
        if (\strlen($bytes) > 8_388_608 || ! hash_equals($trustedDigest, hash('sha256', $bytes))) {
            return null;
        }

        try {
            $decoded = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! \is_array($decoded) || ! $this->schema->accepts($decoded)) {
            return null;
        }

        $result = [];
        foreach ($decoded as $key => $value) {
            if (! \is_string($key)) {
                return null;
            }
            $result[$key] = $value;
        }

        return $result;
    }
}
