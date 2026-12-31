<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Whether a declaration belongs to the API: internal or out of reach, marked with `@api`, or a candidate for
 * being public and unmarked.
 *
 * @internal
 */
enum ApiStatus: string
{
    case Internal = 'internal';
    case NonPublic = 'non-public';
    case ExplicitApi = 'explicit-api';
    case Candidate = 'candidate';

    /** Whether the declaration counts as API, marked or not. */
    public function isApi(): bool
    {
        return \in_array($this, [self::ExplicitApi, self::Candidate], true);
    }
}
