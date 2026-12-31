<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * How sure a provider is that a finding is real.
 *
 * @internal
 */
enum Confidence: string
{
    /** The provider states no confidence. */
    case Unknown = 'unknown';
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
}
