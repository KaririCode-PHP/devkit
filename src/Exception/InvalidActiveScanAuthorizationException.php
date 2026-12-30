<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use JsonException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The owner's authorization of an active scan is malformed, not canonical or names an invalid target.
 *
 * @internal
 */
final class InvalidActiveScanAuthorizationException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message, ?JsonException $previous = null)
    {
        parent::__construct(message: $message, code: 9803, previous: $previous);
    }

    public static function invalidJson(JsonException $failure): self
    {
        return new self('Invalid authorization JSON.', $failure);
    }

    public static function invalidTarget(): self
    {
        return new self('Invalid authorized target.');
    }

    public static function nonCanonicalDocument(): self
    {
        return new self('Authorization document is not canonical.');
    }

    public static function invalidDocument(): self
    {
        return new self('Invalid authorization document.');
    }
}
