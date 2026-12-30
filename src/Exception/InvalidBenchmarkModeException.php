<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Devkit\Performance\RunMode;
use KaririCode\Devkit\ValueObject\PrintableText;

/**
 * A benchmark mode is unknown, missing or not one the plan declares.
 *
 * @internal
 */
final class InvalidBenchmarkModeException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message, public readonly ?string $mode = null)
    {
        parent::__construct(message: $message, code: 9702);
    }

    public static function notInPlan(RunMode $mode): self
    {
        return new self('--mode: ' . $mode->value . ' is not one of performance.modes.', $mode->value);
    }

    public static function unknown(string $mode): self
    {
        return new self('performance.modes: ' . PrintableText::ofIdentifier($mode)->text . ' is not plain, opcache or jit.', $mode);
    }

    public static function missing(): self
    {
        return new self('performance.modes: expected a non-empty list of plain, opcache and jit.');
    }
}
