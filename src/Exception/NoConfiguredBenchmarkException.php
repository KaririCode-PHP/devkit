<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * `perf:cachegrind` has no benchmark to measure in this project.
 *
 * @internal
 */
final class NoConfiguredBenchmarkException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct(message: $message, code: 9725);
    }

    public static function notDeclared(): self
    {
        return new self('Declare the benchmarks in the performance entry of devkit.php: performance.benchmarks.');
    }
}
