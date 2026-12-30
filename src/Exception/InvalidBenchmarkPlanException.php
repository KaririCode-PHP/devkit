<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The `performance.benchmarks` settings are not named benchmarks with valid references.
 *
 * @internal
 */
final class InvalidBenchmarkPlanException extends InvalidArgumentException implements Configuration
{
    private static function identifier(string $value): string
    {
        return 1 === preg_match('/\A[A-Za-z0-9._-]{1,64}\z/', $value) ? $value : '(invalid identifier)';
    }

    private function __construct(string $message, public readonly ?string $context = null, ?\Throwable $previous = null)
    {
        parent::__construct(message: $message, code: 9700, previous: $previous);
    }

    public static function expectedNamedBenchmarks(): self
    {
        return new self('performance.benchmarks: expected benchmarks by name.');
    }

    public static function invalidDefinition(string $name, InvalidArgumentException $previous): self
    {
        return new self('performance.benchmarks.' . self::identifier($name) . ': expected a lower-case name and a script inside the project, with optional arguments (strings), warmup (0 to 100) and reference (a benchmark name).', context: $name, previous: $previous);
    }

    public static function invalidReference(string $name): self
    {
        return new self('performance.benchmarks.' . self::identifier($name) . ': the reference must be another benchmark that has no reference itself.', $name);
    }
}
