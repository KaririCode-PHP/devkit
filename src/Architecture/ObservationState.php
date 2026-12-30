<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * What a verifier says about a requirement.
 *
 * @internal
 */
enum ObservationState: string
{
    case Observed = 'observed';
    /** The verifier found a counterexample. */
    case Disproven = 'disproven';
    case Unknown = 'unknown';
    /** The verifier cannot judge the requirement at all. */
    case Unsupported = 'unsupported';
}
