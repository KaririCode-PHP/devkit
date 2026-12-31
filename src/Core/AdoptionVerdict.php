<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Says whether the run a participant recorded is the one the adoption exercise expects.
 *
 * @internal
 */
enum AdoptionVerdict: string
{
    case Match = 'match';
    case Mismatch = 'mismatch';
}
