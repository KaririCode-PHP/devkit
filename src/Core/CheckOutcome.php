<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Says how a check that gives a verdict ended, and which exit status its command returns for it.
 *
 * @internal
 */
enum CheckOutcome: string
{
    case Passed = 'passed';
    case Failed = 'failed';
    /** Something could not be judged, which is never a pass. */
    case Incomplete = 'incomplete';

    public function exitCode(): int
    {
        return match ($this) {
            self::Passed => 0,
            self::Failed => 1,
            self::Incomplete => 2,
        };
    }
}
