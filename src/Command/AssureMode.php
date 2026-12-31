<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

/**
 * Names what `kcode assure` was asked to do.
 *
 * @internal
 */
enum AssureMode: string
{
    /** The arguments name no mode that can run. */
    case Invalid = 'invalid';
    case Plan = 'plan';
    case Run = 'run';
    case Verify = 'verify';
}
