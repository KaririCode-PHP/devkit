<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\PackageName;

/**
 * An admitted component of the portal: its package, the version it is shown at and the prefix of its routes.
 *
 * @internal
 */
final readonly class DocumentationPortalComponent
{
    public function __construct(
        public PackageName $package,
        public string $version,
        public string $prefix,
    ) {}
}
