<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Security\ArtifactAttestation;

/**
 * Native integration boundary for the independent assessment orchestrator.
 * All policy pins, context and tool identity must be provisioned by that
 * orchestrator. Candidate-controlled configuration is not a trust source.
 *
 * @internal
 */
final readonly class AttestedAdmissionReport
{
    public function __construct(
        private ExecutableAdmissionGate $gate = new ExecutableAdmissionGate(),
    ) {}

    /**
     * @param array{policyBytes: string, policyDigest: string, catalogBytes: string} $inputs
     * @param array{path: string, digest: string} $verifier
     * @param list<array{
     *     attestation: ArtifactAttestation,
     *     signer: array{repository: string, revision: string, ref: string, workflow: string},
     *     expected: array<string, mixed>,
     *     artifacts: array<string, string>
     * }> $entries
     * @return array{exitCode: int, json: string}
     */
    public function execute(array $inputs, array $entries, array $verifier, TrustedExecutionContext $context): array
    {
        $result = $this->gate->evaluatePinned(inputs: $inputs, entries: $entries, verifier: $verifier, context: $context);

        return [
            'exitCode' => $result['exitCode'],
            'json' => json_encode([
                'schemaVersion' => '0.1',
                'scope' => 'experimental-architecture-admission',
                'policySha256' => hash('sha256', $inputs['policyBytes']),
                'catalogSha256' => hash('sha256', $inputs['catalogBytes']),
                ...$result,
            ], JSON_THROW_ON_ERROR),
        ];
    }
}
