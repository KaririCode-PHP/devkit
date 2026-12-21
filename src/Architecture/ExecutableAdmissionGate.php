<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Security\ArtifactAttestation;

/**
 * Experimental fail-closed gate for a trusted architecture assessment plan.
 * The caller owns the policy, signer identities and protected artifact paths.
 * This gate does not replace the existing security or release admission gates.
 */
final readonly class ExecutableAdmissionGate
{
    public function __construct(
        private AttestedAssessment $assessment = new AttestedAssessment(),
    ) {}

    /**
     * @param array<string, bool> $required
     * @param list<array{
     *     attestation: ArtifactAttestation,
     *     signer: array{repository: string, revision: string, ref: string, workflow: string},
     *     expected: array<string, mixed>,
     *     artifacts: array<string, string>
     * }> $entries
     * @return array{exitCode: int, verdict: string, rejected: list<string>, incomplete: list<string>, invalidEvidence: int}
     */
    public function evaluate(array $required, array $entries, string $tool, string $toolDigest): array
    {
        $result = $this->assessment->evaluate($required, $entries, $tool, $toolDigest);
        $exitCode = match ($result['verdict']) {
            'admitted' => 0 === $result['invalidEvidence'] && [] !== $required ? 0 : 2,
            'rejected' => 1,
            default => 2,
        };

        return ['exitCode' => $exitCode, ...$result];
    }
}
