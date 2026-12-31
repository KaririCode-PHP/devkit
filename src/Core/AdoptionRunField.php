<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Names the parts of a run that an adoption exercise compares, as its documents write them.
 *
 * @internal
 */
enum AdoptionRunField: string
{
    case Command = 'command';
    case ExitStatus = 'exit';
    case Stdout = 'stdout';
}
