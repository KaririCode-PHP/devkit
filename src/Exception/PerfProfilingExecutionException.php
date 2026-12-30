<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

/**
 * The profiled workload failed or ran past its deadline.
 *
 * @internal
 */
final class PerfProfilingExecutionException extends RuntimeException implements Runtime
{
    private function __construct(string $message, public readonly int $exitCode)
    {
        parent::__construct(message: $message, code: 9708);
    }

    public static function deadlineExceeded(): self
    {
        return new self('The profiling workload exceeded 30 seconds; evidence is incomplete.', 124);
    }

    public static function workloadFailed(int $exitCode): self
    {
        return new self(\sprintf('The profiling workload exited with status %d; evidence is incomplete.', $exitCode), $exitCode);
    }
}
