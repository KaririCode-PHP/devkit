<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Selects whose conventions the generated configurations follow: generic ones, or those of the KaririCode components.
 *
 * @internal
 */
enum QualityProfile: string
{
    case Generic = 'generic';
    /** The conventions of the KaririCode components. */
    case KaririCode = 'kariricode';
}
