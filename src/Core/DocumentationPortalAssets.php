<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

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
     * @return list<array{path: string, sha256: string, extension: string, base64: string}>
     */
    public function hydrate(string $root, array $sources, array &$issues): array
    {
        $assets = [];
        $total = 0;
        foreach ($sources as $source) {
            if (SourceRole::Asset !== $source->role) {
                continue;
            }
            $path = $source->path;
            $file = $root . '/' . $path;
            $size = filesize($file);
            if (false === $size || $size > 2_000_000 || $total + $size > 20_000_000) {
                $issues[] = 'Portal asset size limit exceeded: ' . $path;

                continue;
            }
            $bytes = file_get_contents($file);
            $format = RasterFormat::ofExtension($source->extension());
            if (false === $bytes || ! $source->matches($bytes) || ! $format instanceof RasterFormat || ! $format->matches($bytes)) {
                $issues[] = 'Invalid portal raster asset or digest: ' . $path;

                continue;
            }
            $total += $size;
            $assets[] = ['path' => $path, 'sha256' => $source->sha256, 'extension' => $format->value, 'base64' => base64_encode($bytes)];
        }

        return $assets;
    }
}
