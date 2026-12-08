<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

enum ExecutionOutcome: string
{
    case Completed = 'completed';
    case SpawnError = 'spawn_error';
    case Timeout = 'timeout';
    case OutputLimit = 'output_limit';
    case IoError = 'io_error';
    case Cancelled = 'cancelled';
    case IsolationUnavailable = 'isolation_unavailable';
    case ContainmentError = 'containment_error';
}
