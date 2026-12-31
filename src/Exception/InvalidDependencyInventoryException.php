<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use JsonException;
use KaririCode\Contract\Exception\Runtime;

/**
 * The SBOM given to a dependency review is not a complete CycloneDX inventory of `kcode sbom`.
 *
 * @internal
 */
final class InvalidDependencyInventoryException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message, ?JsonException $previous = null)
    {
        parent::__construct(message: $message, code: 9802, previous: $previous);
    }

    public static function sizeExceeded(): self
    {
        return new self('SBOM exceeds size limit.');
    }

    public static function invalidJson(JsonException $failure): self
    {
        return new self('Invalid SBOM JSON.', $failure);
    }

    public static function unsupportedDocument(): self
    {
        return new self('Not a CycloneDX 1.5 SBOM of kcode sbom.');
    }

    public static function missingToolchainState(): self
    {
        return new self('The SBOM does not state whether the toolchain was inventoried.');
    }

    public static function invalidComponent(): self
    {
        return new self('Invalid SBOM component.');
    }

    public static function invalidComponentScope(): self
    {
        return new self('An SBOM component has no supported scope or is listed twice.');
    }

    public static function conflictingLockVersions(): self
    {
        return new self('An SBOM lists one package at two versions in one lock.');
    }

    public static function invalidComponentIdentity(): self
    {
        return new self('An SBOM component has no usable name or version.');
    }
}
