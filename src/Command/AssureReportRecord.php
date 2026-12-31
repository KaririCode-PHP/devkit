<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\AssuranceDecision;
use KaririCode\Devkit\Core\AssurancePlan;
use KaririCode\Devkit\Core\AssuranceRunRecord;
use KaririCode\Devkit\Core\CheckOutcome;

/**
 * Projects the end of a `kcode assure` call into the document `--json` prints.
 *
 * @internal
 */
final class AssureReportRecord
{
    /** @return array<string, mixed> */
    public static function fields(AssureReport $report): array
    {
        $policy = $report->plan instanceof AssurancePlan ? AssuranceRunRecord::policy($report->plan) : ['controls' => [], 'disabled' => []];

        return [
            'schema_version' => '1.0',
            'command' => 'assure',
            'mode' => $report->mode->value,
            // A plan that was shown says nothing about the controls, so it does not read as a pass.
            'outcome' => AssureMode::Plan === $report->mode && CheckOutcome::Passed === $report->outcome ? 'planned' : $report->outcome->value,
            'exit_code' => $report->outcome->exitCode(),
            'profile' => $report->plan?->profile->value,
            ...$policy,
            'results' => AssuranceRunRecord::results($report->results),
            'decision' => $report->decision instanceof AssuranceDecision ? AssuranceRunRecord::decision($report->decision) : null,
            'summary_sha256' => $report->summarySha256?->digits,
            // Only a summary that verifies has a decision to repeat.
            'verified' => AssureMode::Verify === $report->mode ? $report->decision instanceof AssuranceDecision : null,
        ];
    }
}
