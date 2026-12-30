<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Core\CheckOutcome;

/**
 * What `kcode perf:audit` found: the scan, and what the policy makes of its findings.
 *
 * @internal
 */
final readonly class AuditOutcome
{
    public function __construct(
        public AuditScan $scan,
        public AuditEvaluation $evaluation,
    ) {}

    /** A file that does not parse was not judged, so the audit is incomplete whatever else it found. */
    public function status(): CheckOutcome
    {
        return match (true) {
            [] !== $this->scan->parseErrors => CheckOutcome::Incomplete,
            $this->evaluation->passed => CheckOutcome::Passed,
            default => CheckOutcome::Failed,
        };
    }
}
