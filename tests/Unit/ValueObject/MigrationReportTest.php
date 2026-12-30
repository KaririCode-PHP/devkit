<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\ValueObject;

use KaririCode\Devkit\ValueObject\MigrationReport;
use KaririCode\Devkit\ValueObject\ScriptRewrite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MigrationReport::class)]
#[CoversClass(ScriptRewrite::class)]
final class MigrationReportTest extends TestCase
{
    #[Test]
    public function hasRedundanciesIsFalseWhenAllEmpty(): void
    {
        $report = new MigrationReport(
            projectRoot: '/app',
            redundantPackages: [],
            redundantConfigFiles: [],
            redundantCachePaths: [],
        );

        $this->assertFalse($report->hasRedundancies);
        $this->assertSame(0, $report->totalItems);
        $this->assertFalse($report->hasPackages());
        $this->assertFalse($report->hasConfigFiles());
        $this->assertFalse($report->hasCachePaths());
    }

    #[Test]
    public function hasRedundanciesIsTrueWhenThereAreRedundantPackages(): void
    {
        $report = new MigrationReport(
            projectRoot: '/app',
            redundantPackages: ['phpunit/phpunit' => '^11.0'],
            redundantConfigFiles: [],
            redundantCachePaths: [],
        );

        $this->assertTrue($report->hasRedundancies);
        $this->assertSame(1, $report->totalItems);
        $this->assertTrue($report->hasPackages());
        $this->assertFalse($report->hasConfigFiles());
    }

    #[Test]
    public function totalItemsCountsAllCategories(): void
    {
        $report = new MigrationReport(
            projectRoot: '/app',
            redundantPackages: ['phpstan/phpstan' => '^2.0', 'vimeo/psalm' => '^6.0'],
            redundantConfigFiles: ['phpstan.neon', 'phpcs.xml'],
            redundantCachePaths: ['.phpunit.cache'],
        );

        $this->assertSame(5, $report->totalItems);
        $this->assertTrue($report->hasRedundancies);
        $this->assertTrue($report->hasPackages());
        $this->assertTrue($report->hasConfigFiles());
        $this->assertTrue($report->hasCachePaths());
    }

    #[Test]
    public function countsTheDockerScaffoldingRelocatedPackagesAndScriptRewrites(): void
    {
        $report = new MigrationReport(
            projectRoot: '/app',
            redundantPackages: [],
            redundantConfigFiles: [],
            redundantCachePaths: [],
            legacyDockerPaths: ['docker/php/Dockerfile', 'compose.yaml'],
            relocatedPackages: ['rector/rector' => '^2.0'],
            scriptRewrites: ['test' => new ScriptRewrite('vendor/bin/phpunit', 'kcode test')],
        );

        $this->assertSame(4, $report->totalItems);
        $this->assertTrue($report->hasRedundancies);
        $this->assertTrue($report->hasDockerPaths());
        $this->assertTrue($report->hasRelocatedPackages());
        $this->assertTrue($report->hasScriptRewrites());
        $this->assertFalse($report->hasPackages());
    }

    #[Test]
    public function changesTheComposerManifestOnlyForPackagesOrScripts(): void
    {
        $none = new MigrationReport('/app', [], ['phpstan.neon'], ['.phpunit.cache'], ['compose.yaml']);
        $removed = new MigrationReport('/app', ['phpunit/phpunit' => '^11.0'], [], []);
        $relocated = new MigrationReport('/app', [], [], [], relocatedPackages: ['rector/rector' => '^2.0']);
        $rewritten = new MigrationReport('/app', [], [], [], scriptRewrites: ['test' => new ScriptRewrite('vendor/bin/phpunit', 'kcode test')]);

        $this->assertTrue($none->hasRedundancies);
        $this->assertTrue($none->hasDockerPaths());
        $this->assertFalse($none->hasRelocatedPackages());
        $this->assertFalse($none->hasScriptRewrites());
        $this->assertFalse($none->changesComposerManifest());
        $this->assertTrue($removed->changesComposerManifest());
        $this->assertTrue($relocated->changesComposerManifest());
        $this->assertTrue($rewritten->changesComposerManifest());
    }
}
