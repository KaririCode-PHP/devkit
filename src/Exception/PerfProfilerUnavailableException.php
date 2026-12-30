<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;
use RuntimeException;

/**
 * The Excimer profiler is not available to the workload.
 *
 * @internal
 */
final class PerfProfilerUnavailableException extends RuntimeException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct(message: $message, code: 9707);
    }

    public static function probeMissing(): self
    {
        return new self('The packaged Excimer probe is missing.');
    }

    public static function extensionMissing(): self
    {
        return new self('Excimer is not loaded in the workload PHP interpreter.');
    }
}
