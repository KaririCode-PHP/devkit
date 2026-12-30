<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Says how a provider ended its part of a scan. It is neither the exit status of a process nor the decision of a
 * policy.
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
