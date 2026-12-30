<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Writes the report of an admission decision, which names the policy and the catalog the decision was taken by.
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
            'policySha256' => Sha256::of($plan->policyBytes)->digits,
            'catalogSha256' => Sha256::of($plan->catalogBytes)->digits,
            'exitCode' => $decision->verdict->exitCode(),
            'verdict' => $decision->verdict->value,
            'rejected' => $decision->rejected,
            'incomplete' => $decision->incomplete,
            'invalidEvidence' => $decision->invalidEvidence,
        ];
    }
}
