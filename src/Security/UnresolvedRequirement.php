<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * A requirement that no locked package satisfies, and the package that has it.
 *
 * @internal
 */
final readonly class UnresolvedRequirement
{
    public function __construct(
        public PackageVersion $package,
        public string $requirement,
    ) {}
}
