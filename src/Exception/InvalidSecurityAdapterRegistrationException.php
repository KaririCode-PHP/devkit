<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

final class InvalidSecurityAdapterRegistrationException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9921);
    }

    public static function wrongType(): self
    {
        return new self('Invalid security adapter.');
    }

    public static function unknownOrDuplicateIdentifier(): self
    {
        return new self('Unknown or duplicate security adapter.');
    }
}
