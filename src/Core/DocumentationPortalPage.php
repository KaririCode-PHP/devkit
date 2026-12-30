<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\PortalPageKind;

/**
 * A page of a portal component: its path, kind and title, and the source file, digest,
 * line and locale of what it shows when it shows a source.
 *
 * @internal
 */
final readonly class DocumentationPortalPage
{
    public function __construct(
        public string $path,
        public PortalPageKind $kind,
        public string $title,
        public ?string $source = null,
        public ?string $sha256 = null,
        public ?int $line = null,
        public ?string $locale = null,
    ) {}
}
