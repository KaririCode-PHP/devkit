<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Whose conventions the generated configurations follow.
 *
 * @internal
 */
enum QualityProfile: string
{
    case Generic = 'generic';
    /** The conventions of the KaririCode components. */
    case KaririCode = 'kariricode';
}
