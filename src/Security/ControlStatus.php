<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * How one control of a release admission ended.
 *
 * @internal
 */
enum ControlStatus: string
{
    case Passed = 'passed';
    case Failed = 'failed';
    /** The control could not be evaluated, which is never a pass. */
    case Incomplete = 'incomplete';
    /** The control states what it found and judges nothing. */
    case Reported = 'reported';
}
