<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Hydrate explicitly inventoried, bounded raster resources only.
 *
 * @internal
 */
final class DocumentationPortalAssets
{
    /**
     * @param list<array{path: string, role: string, sha256: string}> $sources
     * @param list<string> $issues
     * @return list<array{path: string, sha256: string, extension: string, base64: string}>
     */
    public function hydrate(string $root, array $sources, array &$issues): array
    {
        $assets = [];
        $total = 0;
        foreach ($sources as $source) {
            if ('asset' !== $source['role']) {
                continue;
            }
            $path = $source['path'];
            $file = $root . '/' . $path;
            $size = filesize($file);
            if (false === $size || $size > 2_000_000 || $total + $size > 20_000_000) {
                $issues[] = 'Portal asset size limit exceeded: ' . $path;

                continue;
            }
            $bytes = file_get_contents($file);
            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (false === $bytes || hash('sha256', $bytes) !== $source['sha256'] || ! $this->matches($bytes, $extension)) {
                $issues[] = 'Invalid portal raster asset or digest: ' . $path;

                continue;
            }
            $total += $size;
            $assets[] = ['path' => $path, 'sha256' => $source['sha256'], 'extension' => 'jpeg' === $extension ? 'jpg' : $extension, 'base64' => base64_encode($bytes)];
        }

        return $assets;
    }

    private function matches(string $bytes, string $extension): bool
    {
        return match ($extension) {
            'png' => str_starts_with($bytes, "\x89PNG\r\n\x1a\n"),
            'jpg', 'jpeg' => str_starts_with($bytes, "\xff\xd8\xff"),
            'webp' => str_starts_with($bytes, 'RIFF') && 'WEBP' === substr($bytes, 8, 4),
            default => false,
        };
    }
}
