<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use FilesystemIterator;
use KaririCode\Devkit\Core\ComposerScriptRewriter;
use KaririCode\Devkit\Core\MigrationDetector;
use KaririCode\Devkit\Exception\UnreadableProjectFileException;
use KaririCode\Devkit\Tests\Unit\Support\SeesWarnings;
use KaririCode\Devkit\ValueObject\MigrationReport;
use KaririCode\Devkit\ValueObject\ScriptRewrite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

#[CoversClass(MigrationDetector::class)]
#[UsesClass(MigrationReport::class)]
#[UsesClass(ComposerScriptRewriter::class)]
final class MigrationDetectorTest extends TestCase
{
    use SeesWarnings;

    private string $tmpDir;
    private MigrationDetector $detector;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/devkit_migration_test_' . bin2hex(random_bytes(8));
        mkdir($this->tmpDir, 0o777, true);
        $this->detector = new MigrationDetector();
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tmpDir);
    }

    #[Test]
    public function detectReturnsMigrationReport(): void
    {
        file_put_contents($this->tmpDir . '/composer.json', json_encode([
            'name' => 'test/project',
            'require-dev' => [],
        ]));

        $report = $this->detector->detect($this->tmpDir);
        $this->assertInstanceOf(MigrationReport::class, $report);
    }

    #[Test]
    public function detectFindsRedundantPackagesInRequireDev(): void
    {
        file_put_contents($this->tmpDir . '/composer.json', json_encode([
            'name' => 'test/project',
            'require-dev' => [
                'phpunit/phpunit' => '^12.0',
                'phpstan/phpstan' => '^1.0',
            ],
        ]));

        $report = $this->detector->detect($this->tmpDir);
        $this->assertTrue($report->hasRedundancies);
        $this->assertArrayHasKey('phpunit/phpunit', $report->redundantPackages);
        $this->assertArrayHasKey('phpstan/phpstan', $report->redundantPackages);
    }

    #[Test]
    public function detectFindsRedundantConfigFiles(): void
    {
        file_put_contents($this->tmpDir . '/composer.json', json_encode(['name' => 'test/project']));
        file_put_contents($this->tmpDir . '/phpunit.xml', '<phpunit/>');
        file_put_contents($this->tmpDir . '/phpstan.neon', 'parameters:');

        $report = $this->detector->detect($this->tmpDir);
        $this->assertContains('phpunit.xml', $report->redundantConfigFiles);
        $this->assertContains('phpstan.neon', $report->redundantConfigFiles);
    }

    #[Test]
    public function detectFindsRedundantCachePaths(): void
    {
        file_put_contents($this->tmpDir . '/composer.json', json_encode(['name' => 'test/project']));
        mkdir($this->tmpDir . '/.phpunit.cache', 0o777, true);
        file_put_contents($this->tmpDir . '/.php-cs-fixer.cache', '');

        $report = $this->detector->detect($this->tmpDir);
        $this->assertContains('.phpunit.cache', $report->redundantCachePaths);
        $this->assertContains('.php-cs-fixer.cache', $report->redundantCachePaths);
    }

    #[Test]
    public function detectReturnsEmptyReportWhenNothingFound(): void
    {
        file_put_contents($this->tmpDir . '/composer.json', json_encode([
            'name' => 'test/project',
            'require-dev' => ['my/custom-package' => '^1.0'],
        ]));

        $report = $this->detector->detect($this->tmpDir);
        $this->assertFalse($report->hasRedundancies);
        $this->assertEmpty($report->redundantPackages);
        $this->assertEmpty($report->redundantConfigFiles);
        $this->assertEmpty($report->redundantCachePaths);
    }

    #[Test]
    public function detectWorksWithoutComposerJson(): void
    {
        $report = $this->detector->detect($this->tmpDir);
        $this->assertFalse($report->hasRedundancies);
        $this->assertEmpty($report->redundantPackages);
    }

    #[Test]
    public function detectHandlesComposerJsonWithoutRequireDev(): void
    {
        file_put_contents($this->tmpDir . '/composer.json', json_encode([
            'name' => 'test/project',
        ]));

        $report = $this->detector->detect($this->tmpDir);
        $this->assertEmpty($report->redundantPackages);
    }

    #[Test]
    public function detectHandlesMalformedComposerSectionsWithoutInventingRewrites(): void
    {
        file_put_contents($this->tmpDir . '/composer.json', json_encode([
            'name' => 'test/project',
            'require-dev' => 'phpunit/phpunit',
            'scripts' => false,
        ]));

        $report = $this->detector->detect($this->tmpDir);
        self::assertSame([], $report->redundantPackages);
        self::assertSame([], $report->scriptRewrites);
    }

    /** What was not read is no evidence that nothing is redundant. */
    #[Test]
    public function detectNamesTheFileItCannotRead(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every file.');
        }
        file_put_contents($this->tmpDir . '/composer.json', '{}');
        $refused = [];
        $warnings = $this->warningsOf(function () use (&$refused): void {
            foreach (['Makefile', '.env.example', 'composer.json'] as $name) {
                file_put_contents($this->tmpDir . '/' . $name, '{}');
                chmod($this->tmpDir . '/' . $name, 0o000);

                try {
                    $this->detector->detect($this->tmpDir);
                } catch (UnreadableProjectFileException $exception) {
                    $refused[] = $exception->path;
                }
                chmod($this->tmpDir . '/' . $name, 0o600);
            }
        });

        $this->assertSame([$this->tmpDir . '/Makefile', $this->tmpDir . '/.env.example', $this->tmpDir . '/composer.json'], $refused);
        $this->assertSame([], $warnings);
    }

    // ── Since 1.2.0 ───────────────────────────────────────────────

    #[Test]
    public function detectFindsLegacyDockerScaffolding(): void
    {
        file_put_contents($this->tmpDir . '/composer.json', json_encode(['name' => 'kariricode/validator']));
        mkdir($this->tmpDir . '/.docker/php', 0o777, true);
        file_put_contents($this->tmpDir . '/.docker/php/Dockerfile', 'FROM php:8.3-alpine');
        file_put_contents($this->tmpDir . '/docker-compose.yml', 'services: {}');
        file_put_contents($this->tmpDir . '/.env.example', "KARIRI_APP_ENV=develop\nKARIRI_PHP_VERSION=8.3\n# xdebug\nKARIRI_PHP_PORT=9003");
        file_put_contents($this->tmpDir . '/Makefile', "DC := docker-compose\nEXEC_PHP := \$(DC) exec -T php\ntest:\n\t\$(EXEC_PHP) ./vendor/bin/phpunit");

        $report = $this->detector->detect($this->tmpDir);

        $this->assertSame(['.docker', 'docker-compose.yml', '.env.example', 'Makefile'], $report->legacyDockerPaths);
        $this->assertTrue($report->hasDockerPaths());
    }

    #[Test]
    public function detectKeepsEnvExampleAndMakefileThatAreNotDockerTemplates(): void
    {
        file_put_contents($this->tmpDir . '/composer.json', json_encode(['name' => 'kariricode/dotenv']));
        file_put_contents($this->tmpDir . '/.env.example', "KARIRI_APP_ENV=develop\nDATABASE_URL=mysql://localhost");
        file_put_contents($this->tmpDir . '/Makefile', "build:\n\tphp bin/build-phar.php");

        $report = $this->detector->detect($this->tmpDir);

        $this->assertSame([], $report->legacyDockerPaths);
    }

    #[Test]
    public function detectSplitsRemovedAndRelocatedPackages(): void
    {
        file_put_contents($this->tmpDir . '/composer.json', json_encode([
            'name' => 'kariricode/logging',
            'require-dev' => [
                'phpunit/phpunit' => '^10.5',
                'squizlabs/php_codesniffer' => '^3.10',
                'nunomaduro/phpinsights' => '^2.11',
                'enlightn/security-checker' => '^2.0',
                'mockery/mockery' => '^1.6',
                'kariricode/contract' => '^2.11',
            ],
        ]));

        $report = $this->detector->detect($this->tmpDir);

        $this->assertSame([
            'phpunit/phpunit' => '^10.5',
            'squizlabs/php_codesniffer' => '^3.10',
            'nunomaduro/phpinsights' => '^2.11',
            'enlightn/security-checker' => '^2.0',
        ], $report->redundantPackages);
        $this->assertSame(['mockery/mockery' => '^1.6'], $report->relocatedPackages);
    }

    #[Test]
    public function detectFindsSupersededConfigsEvenWhenKeepingRootConfigs(): void
    {
        file_put_contents($this->tmpDir . '/composer.json', json_encode(['name' => 'kariricode/property-inspector']));
        foreach (['phpunit.xml.dist', 'phpstan.neon', 'psalm.xml', 'phpcs.xml', 'phpinsights.php'] as $file) {
            file_put_contents($this->tmpDir . '/' . $file, '');
        }

        $all = $this->detector->detect($this->tmpDir);
        $kept = $this->detector->detect($this->tmpDir, keepConfigs: true);

        $this->assertSame(['phpunit.xml.dist', 'phpstan.neon', 'psalm.xml', 'phpcs.xml', 'phpinsights.php'], $all->redundantConfigFiles);
        $this->assertSame(['phpcs.xml', 'phpinsights.php'], $kept->redundantConfigFiles);
    }

    #[Test]
    public function detectProposesScriptRewrites(): void
    {
        file_put_contents($this->tmpDir . '/composer.json', json_encode([
            'name' => 'kariricode/contract',
            'scripts' => ['test' => 'phpunit', 'sbom' => '@php tools/sbom.php'],
        ]));

        $report = $this->detector->detect($this->tmpDir);

        $this->assertEquals(['test' => new ScriptRewrite('phpunit', 'kcode test')], $report->scriptRewrites);
        $this->assertTrue($report->changesComposerManifest());
    }

    private function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            /** @var SplFileInfo $item */
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($dir);
    }
}
