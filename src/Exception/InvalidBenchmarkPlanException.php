<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Devkit\ValueObject\PrintableText;

/**
 * The `performance.benchmarks` settings are not named benchmarks with valid references.
 *
 * @internal
 */
final class InvalidBenchmarkPlanException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message, public readonly ?string $context = null)
    {
        parent::__construct(message: $message, code: 9700);
    }

    public static function expectedNamedBenchmarks(): self
    {
        return new self('performance.benchmarks: expected benchmarks by name.');
    }

    public static function invalidDefinition(string $name): self
    {
        return new self('performance.benchmarks.' . PrintableText::ofIdentifier($name)->text . ': expected a lower-case name and a script inside the project, with optional arguments (strings), warmup (0 to 100) and reference (a benchmark name).', $name);
    }

    public static function invalidReference(string $name): self
    {
        return new self('performance.benchmarks.' . PrintableText::ofIdentifier($name)->text . ': the reference must be another benchmark that has no reference itself.', $name);
    }
}
