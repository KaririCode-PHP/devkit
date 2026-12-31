<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;
use RuntimeException;

/**
 * The package of DevKit lacks the probe that collects the stack samples.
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
}
