<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/** A mandatory control cannot be marked not applicable as a whole. */
enum PortalControlOutcome: string
{
    case Pass = 'pass';
    case Fail = 'fail';
    case Blocked = 'blocked';
    case NotRun = 'not_run';
}
