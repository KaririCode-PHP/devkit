<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\PortalAsset;
use KaririCode\Devkit\Documentation\RasterFormat;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceRole;

/**
 * Hydrate explicitly inventoried, bounded raster resources only.
 *
 * @internal
 */
final class DocumentationPortalAssets
{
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
            $size = filesize($file);
            if (false === $size || $size > 2_000_000 || $total + $size > 20_000_000) {
                $issues[] = 'Portal asset size limit exceeded: ' . $source->path;

                continue;
            }
            $bytes = file_get_contents($file);
            $format = RasterFormat::ofExtension($source->extension());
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
