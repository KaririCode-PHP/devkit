<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\PackageName;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * A page of the portal in a version of its component: where it is, what it shows and under which title. A page
 * that shows a source names the file and its digest, and the line or the locale when it has one.
 *
 * @internal
 */
final readonly class PortalRoute
{
    public function __construct(
        public string $path,
        public PackageName $package,
        public string $version,
        public PortalPageKind $kind,
        public string $title,
        public ?string $source = null,
        public ?Sha256 $sha256 = null,
        public ?int $line = null,
        public ?Locale $locale = null,
    ) {}
}
