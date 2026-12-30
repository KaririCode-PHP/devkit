<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Says whether an assessment admits a candidate, and with which exit status.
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
