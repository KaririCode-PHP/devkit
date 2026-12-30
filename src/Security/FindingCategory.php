<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What kind of analysis a finding comes from.
 *
 * @internal
 */
enum FindingCategory: string
{
    /** Static analysis of the source. */
    case Sast = 'sast';
    /** Advisories for the dependencies. */
    case Sca = 'sca';
    case Secret = 'secret';
    case Configuration = 'configuration';
    /** The packages of a container image. */
    case Infrastructure = 'infrastructure';
    case Other = 'other';
}
