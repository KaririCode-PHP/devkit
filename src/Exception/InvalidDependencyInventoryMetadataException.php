<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * A property or license of an SBOM component is malformed.
 *
 * @internal
 */
final class InvalidDependencyInventoryMetadataException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9806);
    }

    public static function invalidProperties(): self
    {
        return new self('Invalid SBOM properties.');
    }

    public static function invalidPropertyValue(): self
    {
        return new self('Invalid SBOM property value.');
    }

    public static function invalidProperty(): self
    {
        return new self('Invalid SBOM property.');
    }

    public static function invalidLicenseList(): self
    {
        return new self('Invalid SBOM license list.');
    }

    public static function invalidLicense(): self
    {
        return new self('Invalid SBOM license.');
    }
}
