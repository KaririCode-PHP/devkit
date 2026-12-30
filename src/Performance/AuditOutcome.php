<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Core\CheckOutcome;

/**
 * Decides how `kcode perf:audit` ended, from the scan and from what the policy makes of its findings.
 *
 * @internal
 */
final readonly class AuditOutcome
{
    public function __construct(
        public AuditScan $scan,
        public AuditEvaluation $evaluation,
    ) {}

    /** With a file that was not judged, the audit is incomplete whatever else it found. */
    public function status(): CheckOutcome
    {
        return match (true) {
            [] !== $this->scan->parseErrors => CheckOutcome::Incomplete,
            $this->evaluation->passed => CheckOutcome::Passed,
            default => CheckOutcome::Failed,
        };
    }
}
