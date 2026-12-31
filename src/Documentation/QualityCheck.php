<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A check that `docs:quality` runs, by the name that its document gives it.
 *
 * @internal
 */
enum QualityCheck: string
{
    case Structure = 'structure';
    case Lint = 'lint';
    case References = 'references';
    case Coverage = 'coverage';
    case Examples = 'examples';
    case Provenance = 'provenance';
}
