<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * One provider of the security configuration has an invalid identifier, path, digest or limit.
 *
 * @internal
 */
final class InvalidProviderSpecificationException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9805);
    }

    public static function duplicateProvider(): self
    {
        return new self('Duplicate provider identifier.');
    }

    public static function invalidProviderFields(): self
    {
        return new self('Invalid provider fields.');
    }

    public static function invalidProviderText(): self
    {
        return new self('Invalid provider identifier, version or digest.');
    }

    public static function invalidExecutablePath(): self
    {
        return new self('Invalid provider executable path.');
    }

    public static function invalidProviderLimit(): self
    {
        return new self('Invalid provider time or output limit.');
    }
}
