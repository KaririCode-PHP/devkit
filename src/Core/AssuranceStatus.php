<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Says how one control of an assurance run ended.
 *
 * @internal
 */
enum AssuranceStatus: string
{
    case Passed = 'passed';
    /** The command completed and reported findings. */
    case Failed = 'failed';
    /** The control cannot run here. */
    case Unavailable = 'unavailable';
    /** The command did not complete, or a report of it is missing. */
    case Error = 'error';

    /** Whether the command ran to its end, with or without findings. */
    public function isCompleted(): bool
    {
        return self::Passed === $this || self::Failed === $this;
    }
}
