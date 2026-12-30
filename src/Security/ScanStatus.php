<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Adapter-level status, not a process exit code or policy verdict.
 *
 * @internal
 */
enum ScanStatus: string
{
    case Complete = 'complete';
    case Error = 'error';
    case Timeout = 'timeout';
    case Unavailable = 'unavailable';
    case Skipped = 'skipped';
    case Inconclusive = 'inconclusive';
    case NotApplicable = 'not_applicable';
}
