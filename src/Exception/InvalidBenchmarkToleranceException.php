<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The tolerance of the instruction gate is outside the accepted range.
 *
 * @internal
 */
final class InvalidBenchmarkToleranceException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message, public readonly float $ceiling)
    {
        parent::__construct(message: $message, code: 9703);
    }

    public static function outsideAllowedRange(float $ceiling): self
    {
        return new self(\sprintf('performance.tolerance: expected a fraction above 0 and at most %s.', $ceiling), $ceiling);
    }
}
