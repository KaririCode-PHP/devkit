<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\PortalAsset;
use KaririCode\Devkit\Documentation\RasterFormat;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceRole;

/**
 * Loads the images that a documentation portal carries, and refuses one that is too large, that changed since the
 * inventory or that is not of the format its name says.
 *
 * @internal
 */
final class DocumentationPortalAssets
{
    private const int MAX_ASSET_BYTES = 2_000_000;

    /** What all the assets of a portal may add up to. */
    private const int MAX_PORTAL_BYTES = 20_000_000;

    /**
     * @param list<Source> $sources
     * @param list<string> $issues
     * @return list<PortalAsset>
     */
    public function hydrate(string $root, array $sources, array &$issues): array
    {
        $assets = [];
        $total = 0;
        foreach ($sources as $source) {
            if (SourceRole::Asset !== $source->role) {
                continue;
            }
            $file = $root . '/' . $source->path;
            $size = @filesize($file);
            if (false === $size || $size > self::MAX_ASSET_BYTES || $total + $size > self::MAX_PORTAL_BYTES) {
                $issues[] = 'Portal asset size limit exceeded: ' . $source->path;

                continue;
            }
            $bytes = @file_get_contents($file);
            $format = RasterFormat::ofPath($source->path);
            if (false === $bytes || ! $source->matches($bytes) || ! $format instanceof RasterFormat || ! $format->matches($bytes)) {
                $issues[] = 'Invalid portal raster asset or digest: ' . $source->path;

                continue;
            }
            $total += $size;
            $assets[] = new PortalAsset($source, $format, $bytes);
        }

        return $assets;
    }
}
