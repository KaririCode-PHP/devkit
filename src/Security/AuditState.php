<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Says what a dependency review knows about the findings of one scope: how the audit of its lock ended, or that the
 * evidence holds no such audit.
 *
 * @internal
 */
enum AuditState: string
{
    case Complete = 'complete';
    case Error = 'error';
    case Timeout = 'timeout';
    case Unavailable = 'unavailable';
    case Skipped = 'skipped';
    case Inconclusive = 'inconclusive';
    case NotApplicable = 'not_applicable';
    case NotAssessed = 'not_assessed';

    /** @param ScanStatus|null $audit How the audit ended; null when the evidence holds none */
    public static function of(?ScanStatus $audit): self
    {
        return $audit instanceof ScanStatus ? self::from($audit->value) : self::NotAssessed;
    }
}
