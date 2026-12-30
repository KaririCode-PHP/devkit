<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * What an assessment says about admitting a candidate, and the exit status that says so.
 *
 * @internal
 */
enum AdmissionVerdict: string
{
    case Admitted = 'admitted';
    /** A verified counterexample disproves an obligation. */
    case Rejected = 'rejected';
    /** An obligation was not shown to hold, which is never an admission. */
    case Inconclusive = 'inconclusive';

    public function exitCode(): int
    {
        return match ($this) {
            self::Admitted => 0,
            self::Rejected => 1,
            self::Inconclusive => 2,
        };
    }
}
