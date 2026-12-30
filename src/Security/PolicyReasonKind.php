<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * The rule of the owner policy that the reports of a scan do not meet. The value starts the reason evidence records.
 *
 * @internal
 */
enum PolicyReasonKind: string
{
    case Duplicate = 'duplicate';
    case Missing = 'missing';
    case Unregistered = 'unregistered';
    case PinMismatch = 'pin_mismatch';
    case ScopeMismatch = 'scope_mismatch';
    case Incomplete = 'incomplete';
    case FindingOriginMismatch = 'finding_origin_mismatch';
    case BlockingFinding = 'blocking_finding';
}
