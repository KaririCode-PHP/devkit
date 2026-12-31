<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Takes the decision of an assessment: it loads the pinned plan, holds back each observation whose context the plan or
 * the orchestrator does not accept, and assesses the rest. A plan that cannot be loaded admits nothing. The caller owns
 * the policy, the signer identities and the protected paths. The gate is experimental and does not replace the security
 * and release admission gates.
 *
 * @internal
 */
final readonly class ExecutableAdmissionGate
{
    public function __construct(
        private AttestedAssessment $assessment = new AttestedAssessment(),
    ) {}

    /** @param list<AttestedObservation> $entries */
    public function evaluatePinned(PinnedPlan $plan, array $entries, PinnedVerifier $verifier, TrustedExecutionContext $context): AdmissionDecision
    {
        $policy = new TrustedPolicyLoader()->loadPlan(
            bytes: $plan->policyBytes,
            trustedDigest: $plan->policyDigest,
            catalogBytes: $plan->catalogBytes,
        );
        if (! $policy instanceof TrustedPolicy) {
            return new AdmissionDecision(AdmissionVerdict::Inconclusive, rejected: [], incomplete: [], invalidEvidence: 1);
        }

        $enforcement = new TrustedPolicyEnforcement();
        $accepted = [];
        foreach ($entries as $entry) {
            if ($enforcement->acceptsContext($policy, $entry->expected) && $context->accepts($entry->expected, $entry->signer)) {
                $accepted[] = $entry;
            }
        }

        return $this->assessment->evaluate(required: $policy->required, entries: $accepted, verifier: $verifier)
            ->withInvalidEvidence(\count($entries) - \count($accepted));
    }
}
