<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Devkit\Performance\RunMode;

/**
 * A benchmark mode is unknown, missing or not one the plan declares.
 *
 * @internal
 */
final class InvalidBenchmarkModeException extends InvalidArgumentException implements Configuration
{
    private static function identifier(string $value): string
    {
        return 1 === preg_match('/\A[A-Za-z0-9._-]{1,64}\z/', $value) ? $value : '(invalid identifier)';
    }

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
        return new self('performance.modes: ' . self::identifier($mode) . ' is not plain, opcache or jit.', $mode);
    }

    public static function missing(): self
    {
        return new self('performance.modes: expected a non-empty list of plain, opcache and jit.');
    }
}
