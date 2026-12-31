<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The owner's security configuration is malformed, too large or not canonical.
 *
 * @internal
 */
final class InvalidSecurityConfigurationException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9800);
    }

    public static function sizeExceeded(): self
    {
        return new self('Security configuration exceeds size limit.');
    }

    public static function invalidJson(): self
    {
        return new self('Invalid security configuration JSON.');
    }

    public static function invalidEnvelope(): self
    {
        return new self('Invalid security configuration envelope.');
    }

    public static function invalidRequiredOrProviderList(): self
    {
        return new self('Invalid provider or required-control list.');
    }

    public static function invalidRequiredProvider(): self
    {
        return new self('Unknown or duplicate required provider.');
    }

    public static function invalidProperty(): self
    {
        return new self('Invalid security configuration property.');
    }

    public static function duplicateProperty(): self
    {
        return new self('Duplicate security configuration property.');
    }
}
