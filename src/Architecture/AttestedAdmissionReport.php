<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Runs an assessment for the orchestrator that starts it, and gives back the exit status and the JSON report. The
 * orchestrator must provide every pin, the context and the identity of the tool: a configuration that the candidate
 * controls is not a source of trust.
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
