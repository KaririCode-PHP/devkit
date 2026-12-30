<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The committed instruction baseline is not a valid document, or one of its lanes is invalid.
 *
 * @internal
 */
final class InvalidInstructionBaselineException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message, public readonly ?string $lane = null)
    {
        parent::__construct(message: $message, code: 9720);
    }

    public static function invalidDocument(): self
    {
        return new self('The instruction baseline is not a schema 1.0 document with a php_version.');
    }

    public static function invalidLane(string $lane): self
    {
        return new self('The instruction baseline has an invalid lane ' . self::safeLane($lane) . '.', $lane);
    }

    private static function safeLane(string $lane): string
    {
        return 1 === preg_match('~\A[A-Za-z0-9._/-]{1,80}\z~', $lane) ? $lane : '(invalid identifier)';
    }
}
