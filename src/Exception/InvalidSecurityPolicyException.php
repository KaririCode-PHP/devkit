<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The owner's security policy has another schema or an unknown severity.
 *
 * @internal
 */
final class InvalidSecurityPolicyException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Invalid security policy.', 9926);
    }

    public static function schemaOrSeverityIsInvalid(): self
    {
        return new self();
    }
}
