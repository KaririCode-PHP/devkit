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
    private function evaluate(array $required, array $entries, string $tool, string $toolDigest): array
    {
        $result = $this->assessment->evaluate($required, $entries, $tool, $toolDigest);
        $exitCode = match ($result['verdict']) {
            'admitted' => 0 === $result['invalidEvidence'] && [] !== $required ? 0 : 2,
            'rejected' => 1,
            default => 2,
        };

        return ['exitCode' => $exitCode, ...$result];
    }

    /**
     * @param array{policyBytes: string, policyDigest: string, catalogBytes: string} $inputs
     * @param array{path: string, digest: string} $verifier
     * @param list<array{
     *     attestation: ArtifactAttestation,
     *     signer: array{repository: string, revision: string, ref: string, workflow: string},
     *     expected: array<string, mixed>,
     *     artifacts: array<string, string>
     * }> $entries
     * @return array{exitCode: int, verdict: string, rejected: list<string>, incomplete: list<string>, invalidEvidence: int}
     */
    public function evaluatePinned(array $inputs, array $entries, array $verifier, TrustedExecutionContext $context): array
    {
        $catalogBytes = $inputs['catalogBytes'];
        $policy = new TrustedPolicyLoader()->load(bytes: $inputs['policyBytes'], trustedDigest: $inputs['policyDigest'], catalogBytes: $catalogBytes);
        $enforcement = new TrustedPolicyEnforcement();
        if (null === $policy || ! $enforcement->acceptsCatalog($policy, $catalogBytes)) {
            return ['exitCode' => 2, 'verdict' => 'inconclusive', 'rejected' => [], 'incomplete' => [], 'invalidEvidence' => 1];
        }

        $accepted = array_values(array_filter($entries, static fn(array $entry): bool => $enforcement->acceptsContext($policy, $entry['expected']) && $context->accepts($entry['expected'], $entry['signer'])));
        $result = $this->evaluate(required: $policy['required'], entries: $accepted, tool: $verifier['path'], toolDigest: $verifier['digest']);
        $result['invalidEvidence'] += \count($entries) - \count($accepted);
        if (0 !== $result['invalidEvidence'] && 0 === $result['exitCode']) {
            $result['exitCode'] = 2;
            $result['verdict'] = 'inconclusive';
        }

        return $result;
    }
}
