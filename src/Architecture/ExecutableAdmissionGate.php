<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Security\ArtifactAttestation;

/**
 * Experimental fail-closed gate for a trusted architecture assessment plan.
 * The caller owns the policy, signer identities and protected artifact paths.
 * This gate does not replace the existing security or release admission gates.
 *
 * @internal
 */
final readonly class ExecutableAdmissionGate
{
    public function __construct(
        private AttestedAssessment $assessment = new AttestedAssessment(),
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
     * @return array{exitCode: int, verdict: string, rejected: list<string>, incomplete: list<string>, invalidEvidence: int}
     */
    public function evaluatePinned(array $inputs, array $entries, array $verifier, TrustedExecutionContext $context): array
    {
        $policy = new TrustedPolicyLoader()->loadPlan(
            bytes: $inputs['policyBytes'],
            trustedDigest: $inputs['policyDigest'],
            catalogBytes: $inputs['catalogBytes'],
        );
        if (null === $policy) {
            return ['exitCode' => 2, 'verdict' => 'inconclusive', 'rejected' => [], 'incomplete' => [], 'invalidEvidence' => 1];
        }

        $enforcement = new TrustedPolicyEnforcement();
        $accepted = [];
        foreach ($entries as $entry) {
            if ($enforcement->acceptsContext($policy, $entry['expected']) && $context->accepts($entry['expected'], $entry['signer'])) {
                $accepted[] = $entry;
            }
        }

        $assessment = $this->assessment->evaluate(
            required: $policy['required'],
            entries: $accepted,
            tool: $verifier['path'],
            toolDigest: $verifier['digest'],
        );
        $result = AdmissionEvaluator::accountForInvalidEvidence($assessment, \count($entries) - \count($accepted));
        $exitCode = match ($result['verdict']) {
            'admitted' => 0,
            'rejected' => 1,
            default => 2,
        };

        return ['exitCode' => $exitCode, ...$result];
    }
}
