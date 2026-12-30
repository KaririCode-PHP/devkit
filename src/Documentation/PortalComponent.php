<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A component of the portal: the export it is shown from, the version it is shown at, and the path of its
 * overview.
 *
 * @internal
 */
final readonly class PortalComponent
{
    public function __construct(
        public AdmittedExport $export,
        public string $version,
        public string $route,
    ) {}
}
