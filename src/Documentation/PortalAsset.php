<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * An image that the portal carries, with the bytes that its source had when it was inventoried.
 *
 * @internal
 */
final readonly class PortalAsset
{
    public function __construct(
        public Source $source,
        public RasterFormat $format,
        public string $bytes,
    ) {}
}
