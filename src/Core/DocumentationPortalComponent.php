<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * An admitted component of the portal: its package, the version it is shown at and the prefix of its routes.
 *
 * @internal
 */
final readonly class DocumentationPortalComponent
{
    public function __construct(
        public string $package,
        public string $version,
        public string $prefix,
    ) {}
}
