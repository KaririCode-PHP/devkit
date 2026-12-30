<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * One version of a package, or of the project itself.
 *
 * @internal
 */
final readonly class PackageVersion
{
    public function __construct(
        public string $name,
        public string $version,
    ) {}
}
