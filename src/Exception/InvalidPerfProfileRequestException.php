<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;
use RuntimeException;

/**
 * A call of `perf:profile` does not name a workload it may run in this project.
 *
 * @internal
 */
final class InvalidPerfProfileRequestException extends RuntimeException implements Configuration
{
    public const string USAGE = 'kcode perf:profile <script.php> [--period-ms=10] [--json]';

    private function __construct(string $message)
    {
        parent::__construct(message: $message, code: 9706);
    }

    public static function containerNotSupported(): self
    {
        return new self('Stack collection currently requires --no-docker.');
    }

    public static function invalidInvocation(): self
    {
        return new self('Usage: ' . self::USAGE);
    }

    public static function projectRootUnresolved(): self
    {
        return new self('The Composer project root could not be resolved.');
    }

    public static function workloadUnresolved(): self
    {
        return new self('The PHP workload could not be resolved.');
    }

    public static function workloadNotAllowed(): self
    {
        return new self('Profile a readable PHP script inside the current Composer project.');
    }

    public static function invalidPeriod(): self
    {
        return new self('The profiling period must be an integer from 2 to 1000 ms.');
    }
}
