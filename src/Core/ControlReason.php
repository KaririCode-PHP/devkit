<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Says why a control ended as it did. Each reason belongs to one status. The codes are fixed: nothing a command
 * printed is ever one.
 *
 * @internal
 */
enum ControlReason: string
{
    case Completed = 'completed';
    case Findings = 'findings';
    case ToolNotInstalled = 'tool-not-installed';
    case InputsNotSupplied = 'inputs-not-supplied';
    case UnexpectedExitStatus = 'unexpected-exit-status';
    case ReportNotAdmitted = 'report-not-admitted';
    case ReportNotWritten = 'report-not-written';

    public function status(): AssuranceStatus
    {
        return match ($this) {
            self::Completed => AssuranceStatus::Passed,
            self::Findings => AssuranceStatus::Failed,
            self::ToolNotInstalled, self::InputsNotSupplied => AssuranceStatus::Unavailable,
            self::UnexpectedExitStatus, self::ReportNotAdmitted, self::ReportNotWritten => AssuranceStatus::Error,
        };
    }

    /** The reason as the line of a control states it; empty when there is nothing to say. */
    public function note(): string
    {
        return match ($this) {
            self::Completed => '',
            self::Findings => 'the command reported findings',
            self::ToolNotInstalled => 'a tool of this control is not installed',
            self::InputsNotSupplied => 'needs the declared source and the four --security options',
            self::UnexpectedExitStatus => 'the command did not complete',
            self::ReportNotAdmitted => 'the command gave no admissible report',
            self::ReportNotWritten => 'a report of the command was not written',
        };
    }
}
