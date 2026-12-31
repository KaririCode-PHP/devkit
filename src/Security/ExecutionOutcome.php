<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * How the process of a provider ended: completed, or stopped by which limit or failure.
 *
 * @internal
 */
enum ExecutionOutcome: string
{
    case Completed = 'completed';
    case SpawnError = 'spawn_error';
    case Timeout = 'timeout';
    case OutputLimit = 'output_limit';
    case IoError = 'io_error';
    case Cancelled = 'cancelled';
}
