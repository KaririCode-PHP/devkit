<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * How one example ended: it passed, it failed, it was stopped at its time limit, PHP could not start, or it
 * is a sketch that is not run.
 *
 * @internal
 */
enum ExampleStatus: string
{
    case Passed = 'passed';
    case Failed = 'failed';
    case Timeout = 'timeout';
    case Incomplete = 'incomplete';
    case Skipped = 'skipped';
}
