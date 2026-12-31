<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationPortalAssets;
use KaririCode\Devkit\Documentation\PortalAsset;
use KaririCode\Devkit\Documentation\RasterFormat;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationPortalAssets::class)]
#[CoversClass(RasterFormat::class)]
#[CoversClass(Source::class)]
#[CoversClass(PortalAsset::class)]
final class DocumentationPortalAssetsTest extends DocumentationProjectTestCase
{
    private const string PNG = "\x89PNG\r\n\x1a\n";
    private const string JPEG = "\xff\xd8\xff\xe0";
    private const string WEBP = "RIFF\x00\x00\x00\x00WEBPVP8 ";

    #[Test]
    public function hydratesEachInventoriedRasterAssetWhoseBytesMatchItsExtension(): void
    {
        $sources = [
            $this->source('docs/assets/chart.png', self::PNG),
            $this->source('docs/assets/photo.jpg', self::JPEG),
            $this->source('docs/assets/scan.JPEG', self::JPEG),
            $this->source('docs/assets/icon.webp', self::WEBP),
            $this->source('docs/guide.md', "# Guide\n", SourceRole::Document),
        ];
        $issues = [];

        $assets = new DocumentationPortalAssets()->hydrate($this->root, $sources, $issues);

        $this->assertSame([], $issues);
        $this->assertSame([
            ['path' => 'docs/assets/chart.png', 'sha256' => hash('sha256', self::PNG), 'extension' => 'png', 'base64' => base64_encode(self::PNG)],
            ['path' => 'docs/assets/photo.jpg', 'sha256' => hash('sha256', self::JPEG), 'extension' => 'jpg', 'base64' => base64_encode(self::JPEG)],
            ['path' => 'docs/assets/scan.JPEG', 'sha256' => hash('sha256', self::JPEG), 'extension' => 'jpg', 'base64' => base64_encode(self::JPEG)],
            ['path' => 'docs/assets/icon.webp', 'sha256' => hash('sha256', self::WEBP), 'extension' => 'webp', 'base64' => base64_encode(self::WEBP)],
        ], array_map(static fn(PortalAsset $asset): array => ['path' => $asset->source->path, 'sha256' => $asset->source->sha256->digits, 'extension' => $asset->format->value, 'base64' => base64_encode($asset->bytes)], $assets));
    }

    #[Test]
    public function refusesBytesThatAreNotTheRasterTheExtensionNames(): void
    {
        $sources = [
            $this->source('docs/assets/fake.jpg', self::PNG),
            $this->source('docs/assets/fake.webp', 'RIFF0000WAVE'),
            $this->source('docs/assets/vector.svg', '<svg/>'),
        ];
        $issues = [];

        $this->assertSame([], new DocumentationPortalAssets()->hydrate($this->root, $sources, $issues));
        $this->assertSame([
            'Invalid portal raster asset or digest: docs/assets/fake.jpg',
            'Invalid portal raster asset or digest: docs/assets/fake.webp',
            'Invalid portal raster asset or digest: docs/assets/vector.svg',
        ], $issues);
    }

    #[Test]
    public function refusesAnAssetOverTheSizeLimitOfOneAssetOrOfAllOfThem(): void
    {
        $large = $this->source('docs/assets/large.png', self::PNG . str_repeat("\0", 2_000_001 - \strlen(self::PNG)));
        $limit = $this->source('docs/assets/limit.png', self::PNG . str_repeat("\0", 1_999_999 - \strlen(self::PNG)));
        $issues = [];

        // Ten assets of just under 2 MB fit in the 20 MB the portal holds; the eleventh does not.
        $assets = new DocumentationPortalAssets()->hydrate($this->root, [$large, ...array_fill(0, 11, $limit)], $issues);

        $this->assertCount(10, $assets);
        $this->assertSame([
            'Portal asset size limit exceeded: docs/assets/large.png',
            'Portal asset size limit exceeded: docs/assets/limit.png',
        ], $issues);
    }

    private function source(string $path, string $bytes, SourceRole $role = SourceRole::Asset): Source
    {
        $this->write($path, $bytes);

        return new Source($path, $role, Sha256::of($bytes));
    }
}
