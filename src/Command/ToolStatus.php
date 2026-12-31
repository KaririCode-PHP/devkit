<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

/**
 * Says how one tool of a quality command ended, as the JSON report of the command writes it.
 *
 * @internal
 */
enum ToolStatus: string
{
    case Passed = 'passed';
    case Failed = 'failed';

    /** It did not run. */
    case Skipped = 'skipped';
}
