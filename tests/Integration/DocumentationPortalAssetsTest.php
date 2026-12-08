<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Core\DocumentationPortalAssets;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationPortalAssets::class)]
final class DocumentationPortalAssetsTest extends KcodeTestCase
{
    #[Test]
    public function hydratesOnlyInventoriedRasterAssets(): void
    {
        mkdir($this->projectRoot . '/docs/assets', 0o700, true);
        file_put_contents($this->projectRoot . '/README.md', "# Demo\n");
        file_put_contents($this->projectRoot . '/LICENSE', 'MIT');
        $png = "\x89PNG\r\n\x1a\n";
        file_put_contents($this->projectRoot . '/docs/assets/chart.png', $png);
        file_put_contents($this->projectRoot . '/docs/assets/unsafe.svg', '<svg/>');
        file_put_contents($this->projectRoot . '/docs/ignored.png', $png);
        $export = $this->kcode(['docs:export']);
        $this->assertSame(0, $export['exitCode'], $export['stdout'] . $export['stderr']);
        file_put_contents($this->projectRoot . '/knowledge.json', $export['stdout']);
        $result = $this->kcode(['docs:portal:content', '--preview', 'knowledge.json']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([['path' => 'docs/assets/chart.png', 'sha256' => hash('sha256', $png), 'extension' => 'png', 'base64' => base64_encode($png)]], $report['assets']);
        file_put_contents($this->projectRoot . '/docs/assets/chart.png', 'not a raster');
        $export = $this->kcode(['docs:export']);
        $this->assertSame(0, $export['exitCode']);
        file_put_contents($this->projectRoot . '/knowledge.json', $export['stdout']);
        $result = $this->kcode(['docs:portal:content', '--preview', 'knowledge.json']);
        $this->assertSame(1, $result['exitCode']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([], $report['assets']);
        $this->assertStringContainsString('Invalid portal raster asset', $report['issues'][0]);
    }
}
