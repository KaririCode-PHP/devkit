<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * One benchmark of `performance.benchmarks` has an invalid name, script, argument, warm-up or reference.
 *
 * @internal
 */
final class InvalidBenchmarkDefinitionException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct(message: $message, code: 9701);
    }

    public static function invalidName(): self
    {
        return new self('The benchmark name does not match the required format.');
    }

    public static function invalidScript(): self
    {
        return new self('The benchmark script is not a readable file inside the project.');
    }

    public static function invalidArguments(): self
    {
        return new self('The benchmark arguments must be a list of strings.');
    }

    public static function invalidWarmup(): self
    {
        return new self('The benchmark warmup must be an integer.');
    }

    public static function invalidReference(): self
    {
        return new self('The benchmark reference must be a benchmark name.');
    }
}
