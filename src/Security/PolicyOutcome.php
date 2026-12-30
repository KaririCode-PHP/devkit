<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What a policy decision means for the caller of a scan.
 *
 * @internal
 */
enum PolicyOutcome: string
{
    /** Every required control completed and no finding blocks. */
    case Passed = 'passed';
    /** Every selected control completed, and findings block. */
    case Failed = 'failed';
    /** A control is missing or did not complete, whatever else was found. */
    case Incomplete = 'incomplete';
}
