<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Projects an admission decision into its versioned report, which names the policy and the catalog it was taken by.
 *
 * @internal
 */
final class AdmissionReportRecord
{
    /** @return array<string, mixed> */
    public static function fields(PinnedPlan $plan, AdmissionDecision $decision): array
    {
        return [
            'schemaVersion' => '0.1',
            'scope' => 'experimental-architecture-admission',
            'policySha256' => hash('sha256', $plan->policyBytes),
            'catalogSha256' => hash('sha256', $plan->catalogBytes),
            'exitCode' => $decision->verdict->exitCode(),
            'verdict' => $decision->verdict->value,
            'rejected' => $decision->rejected,
            'incomplete' => $decision->incomplete,
            'invalidEvidence' => $decision->invalidEvidence,
        ];
    }
}
