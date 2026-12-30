<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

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

    /** @param list<AttestedObservation> $entries */
    public function execute(PinnedPlan $plan, array $entries, PinnedVerifier $verifier, TrustedExecutionContext $context): AdmissionReport
    {
        $decision = $this->gate->evaluatePinned(plan: $plan, entries: $entries, verifier: $verifier, context: $context);

        return new AdmissionReport($decision->verdict->exitCode(), json_encode(AdmissionReportRecord::fields($plan, $decision), JSON_THROW_ON_ERROR));
    }
}
