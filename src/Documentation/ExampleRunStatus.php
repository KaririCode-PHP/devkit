<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The result of running every example of a project. A run that could not start an example is incomplete, and
 * never passes.
 *
 * @internal
 */
enum ExampleRunStatus: string
{
    case Passed = 'passed';
    case Failed = 'failed';
    case Incomplete = 'incomplete';

    /** The exit status of `docs:examples:run`. */
    public function exitCode(): int
    {
        return match ($this) {
            self::Passed => 0,
            self::Failed => 1,
            self::Incomplete => 2,
        };
    }
}
