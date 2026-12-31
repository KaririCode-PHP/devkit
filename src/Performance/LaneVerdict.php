<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Names what the instruction gate can say about one lane.
 *
 * @internal
 */
enum LaneVerdict: string
{
    /** Within the tolerance of the baseline. */
    case Passed = 'passed';
    case Regressed = 'regressed';
    /** Below the baseline by more than the tolerance: it passes, and `--update-baseline` would record it. */
    case Improved = 'improved';
    /** The baseline lacks the lane, or counted it on another PHP version. */
    case Undecided = 'undecided';
}
