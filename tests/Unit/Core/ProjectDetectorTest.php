<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use FilesystemIterator;
use KaririCode\Devkit\Core\DevkitConfig;
use KaririCode\Devkit\Core\ProjectContext;
use KaririCode\Devkit\Core\ProjectDetector;
use KaririCode\Devkit\Core\QualityProfile;
use KaririCode\Devkit\Exception\ConfigurationException;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\ValueObject\DockerSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

#[CoversClass(ProjectDetector::class)]
#[UsesClass(ProjectContext::class)]
#[UsesClass(DevkitConfig::class)]
#[UsesClass(DockerSettings::class)]
final class ProjectDetectorTest extends TestCase
{
    private string $tmpDir;
    private ProjectDetector $detector;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/devkit_detector_test_' . bin2hex(random_bytes(8));
        mkdir($this->tmpDir, 0o777, true);
        $this->detector = new ProjectDetector();
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tmpDir);
    }

    #[Test]
    public function detectThrowsWhenComposerJsonMissing(): void
    {
        $this->expectException(DevkitException::class);
        $this->detector->detect($this->tmpDir);
    }

    #[Test]
    public function detectRejectsAManifestThatIsNotValidJson(): void
    {
        foreach (['{"name": "kariricode/demo",', '', 'name = kariricode/demo', '"kariricode/demo"', 'null', '42'] as $manifest) {
            file_put_contents($this->tmpDir . '/composer.json', $manifest);

            try {
                $this->detector->detect($this->tmpDir);
                $this->fail('A manifest that is not valid JSON was accepted: ' . $manifest);
            } catch (DevkitException $exception) {
                $this->assertSame(\sprintf('The composer.json in "%s" is not valid JSON. Fix the file and run again.', $this->tmpDir), $exception->getMessage());
            }
        }
    }

    #[Test]
    public function detectThrowsWhenComposerJsonCannotBeRead(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every file.');
        }
        $this->writeComposer(['name' => 'test/pkg']);
        chmod($this->tmpDir . '/composer.json', 0o000);
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });

        try {
            $this->detector->detect($this->tmpDir);
            $this->fail('A manifest that cannot be read was accepted.');
        } catch (DevkitException $exception) {
            $this->assertSame(\sprintf('No composer.json found in "%s". Run from a PHP project root.', $this->tmpDir), $exception->getMessage());
        } finally {
            restore_error_handler();
        }
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('Failed to open stream: Permission denied', $warnings[0]);
    }

    #[Test]
    public function detectReturnsProjectContext(): void
    {
        $this->writeComposer([
            'name' => 'vendor/project',
            'autoload' => ['psr-4' => ['Vendor\\Project\\' => 'src/']],
            'autoload-dev' => ['psr-4' => ['Vendor\\Project\\Tests\\' => 'tests/']],
        ]);
        mkdir($this->tmpDir . '/src', 0o777, true);

        $ctx = $this->detector->detect($this->tmpDir);
        $this->assertInstanceOf(ProjectContext::class, $ctx);
    }

    #[Test]
    public function detectParsesProjectName(): void
    {
        $this->writeComposer(['name' => 'acme/my-lib']);
        $ctx = $this->detector->detect($this->tmpDir);
        $this->assertSame('acme/my-lib', $ctx->projectName);
    }

    #[Test]
    public function detectFallsBackToDirectoryNameWhenNoComposerName(): void
    {
        $this->writeComposer([]);
        $ctx = $this->detector->detect($this->tmpDir);
        $this->assertSame(basename($this->tmpDir), $ctx->projectName);
    }

    #[Test]
    public function detectParsesNamespaceFromPsr4(): void
    {
        $this->writeComposer([
            'name' => 'vendor/project',
            'autoload' => ['psr-4' => ['Acme\\Lib\\' => 'src/']],
        ]);
        $ctx = $this->detector->detect($this->tmpDir);
        $this->assertStringContainsString('Acme', $ctx->namespace);
    }

    #[Test]
    public function detectUsesDefaultPhpVersionWhenMissing(): void
    {
        $this->writeComposer(['name' => 'test/pkg']);
        $ctx = $this->detector->detect($this->tmpDir);
        $this->assertNotEmpty($ctx->phpVersion);
    }

    #[Test]
    public function detectParsesPhpVersionFromRequire(): void
    {
        $this->writeComposer([
            'name' => 'test/pkg',
            'require' => ['php' => '>=8.3'],
        ]);
        $ctx = $this->detector->detect($this->tmpDir);
        $this->assertStringContainsString('8.3', $ctx->phpVersion);
    }

    #[Test]
    public function detectSetsDefaultSourceDirWhenSrcNotInPsr4(): void
    {
        mkdir($this->tmpDir . '/src', 0o777, true);
        $this->writeComposer(['name' => 'test/pkg']);
        $ctx = $this->detector->detect($this->tmpDir);
        $this->assertNotEmpty($ctx->sourceDirs);
    }

    #[Test]
    public function detectSetsDefaultTestDirWhenTestsNotInPsr4(): void
    {
        mkdir($this->tmpDir . '/tests', 0o777, true);
        $this->writeComposer(['name' => 'test/pkg']);
        $ctx = $this->detector->detect($this->tmpDir);
        $this->assertNotEmpty($ctx->testDirs);
    }

    #[Test]
    public function detectNamesTheStandardSuitesOfTheTestDirectory(): void
    {
        foreach (['Unit', 'Integration', 'Fixtures'] as $directory) {
            mkdir($this->tmpDir . '/tests/' . $directory, 0o777, true);
        }
        $this->writeComposer(['name' => 'test/pkg']);

        $this->assertSame(['Unit' => 'tests/Unit', 'Integration' => 'tests/Integration'], $this->detector->detect($this->tmpDir)->testSuites);
    }

    #[Test]
    public function detectLoadsDevkitConfigOverrides(): void
    {
        $this->writeComposer(['name' => 'test/pkg']);
        file_put_contents($this->tmpDir . '/devkit.php', "<?php return ['phpstan_level' => 7];");

        $ctx = $this->detector->detect($this->tmpDir);
        $this->assertSame(7, $ctx->phpstanLevel);
    }

    #[Test]
    public function detectRefusesADirectoryListThatHoldsAnythingButStrings(): void
    {
        $this->writeComposer(['name' => 'test/pkg']);
        file_put_contents($this->tmpDir . '/devkit.php', "<?php return ['exclude_dirs' => ['src/Contract', 7]];");

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Invalid devkit.php key "exclude_dirs": Expected a list of strings, got array.');

        $this->detector->detect($this->tmpDir);
    }

    #[Test]
    public function detectKeepsTheDirectoriesOfEachNamespaceAndLeavesOutAnEntryOfAnotherForm(): void
    {
        mkdir($this->tmpDir . '/lib');
        mkdir($this->tmpDir . '/src');
        $this->writeComposer(['name' => 'test/pkg', 'autoload' => ['psr-4' => ['Acme\\' => ['lib/', 'src/'], 'Other\\' => 7]]]);

        $ctx = $this->detector->detect($this->tmpDir);

        $this->assertSame([$this->tmpDir . '/lib', $this->tmpDir . '/src'], $ctx->sourceDirs);
        $this->assertSame('Acme', $ctx->namespace);
    }

    #[Test]
    public function detectFlagsKaririCodePackagesAsComponents(): void
    {
        $this->writeComposer(['name' => 'kariricode/validator']);

        $this->assertTrue($this->detector->detect($this->tmpDir)->kaririCodeComponent);
    }

    #[Test]
    public function detectDoesNotFlagThirdPartyPackages(): void
    {
        $this->writeComposer(['name' => 'acme/library']);

        $this->assertFalse($this->detector->detect($this->tmpDir)->kaririCodeComponent);
    }

    #[Test]
    public function detectTreatsDevkitConfigAsAnOptIn(): void
    {
        $this->writeComposer(['name' => 'acme/library']);
        file_put_contents($this->tmpDir . '/devkit.php', '<?php return [];');

        $this->assertTrue($this->detector->detect($this->tmpDir)->kaririCodeComponent);
    }

    #[Test]
    public function genericProfileIncludesContractsAndDoesNotForcePhp84Migration(): void
    {
        $this->writeComposer(['name' => 'acme/library', 'require' => ['php' => '^8.3']]);
        file_put_contents($this->tmpDir . '/devkit.php', '<?php return [];');
        $context = $this->detector->detect($this->tmpDir);

        $this->assertSame(QualityProfile::Generic, $context->qualityProfile);
        $this->assertTrue($context->autoProvision);
        $this->assertSame([], $context->excludeDirs);
        $this->assertSame(['@PSR12' => true], $context->csFixerRules);
        $this->assertSame(['SetList::CODE_QUALITY'], $context->rectorSets);
    }

    #[Test]
    public function explicitPolicyIsIndependentOfComposerVendor(): void
    {
        file_put_contents($this->tmpDir . '/devkit.php', "<?php return ['quality_profile' => 'generic', 'auto_provision' => false];");
        $this->writeComposer(['name' => 'kariricode/example']);
        $first = $this->detector->detect($this->tmpDir);
        $this->writeComposer(['name' => 'acme/example']);
        $second = $this->detector->detect($this->tmpDir);

        $this->assertSame($first->csFixerRules, $second->csFixerRules);
        $this->assertSame($first->rectorSets, $second->rectorSets);
        $this->assertSame($first->excludeDirs, $second->excludeDirs);
        $this->assertFalse($first->autoProvision);
        $this->assertFalse($second->autoProvision);
    }

    #[Test]
    public function externalProjectCanSelectHistoricalProfile(): void
    {
        $this->writeComposer(['name' => 'acme/library']);
        file_put_contents($this->tmpDir . '/devkit.php', "<?php return ['quality_profile' => 'kariricode', 'exclude_dirs' => []];");
        $context = $this->detector->detect($this->tmpDir);

        $this->assertSame(QualityProfile::KaririCode, $context->qualityProfile);
        $this->assertTrue($context->csFixerRules['@PHP84Migration']);
        $this->assertSame([], $context->excludeDirs);
        $this->assertContains('LevelSetList::UP_TO_PHP_84', $context->rectorSets);
    }

    #[Test]
    public function committedLockAdoptsAnExternalProjectWithoutConfig(): void
    {
        $this->writeComposer(['name' => 'acme/library']);
        file_put_contents($this->tmpDir . '/devkit.lock', '{}');

        $this->assertTrue($this->detector->detect($this->tmpDir)->autoProvision);
    }

    #[Test]
    public function legacyDefaultsRemainCompatible(): void
    {
        $this->writeComposer(['name' => 'kariricode/validator']);
        $context = $this->detector->detect($this->tmpDir);

        $this->assertTrue($context->autoProvision);
        $this->assertSame(QualityProfile::KaririCode, $context->qualityProfile);
        $this->assertSame(['src/Contract'], $context->excludeDirs);
    }

    /**
     * The generated rector.php names every default set as a constant of the installed Rector, so a set that a
     * Rector release removes stops `kcode rector` and `kcode format` before they read a file. Rector removed
     * SetList::EARLY_RETURN when it moved those rules into SetList::CODE_QUALITY.
     */
    #[Test]
    #[DataProvider('packagesOfEachProfile')]
    public function everyDefaultRectorSetExistsInTheInstalledRector(string $package): void
    {
        $this->writeComposer(['name' => $package]);
        $context = $this->detector->detect($this->tmpDir);

        $this->assertNotSame([], $context->rectorSets);
        foreach ($context->rectorSets as $set) {
            $this->assertTrue(\defined('Rector\\Set\\ValueObject\\' . $set), "The installed Rector defines no {$set}.");
        }
    }

    /** @return iterable<string, array{string}> */
    public static function packagesOfEachProfile(): iterable
    {
        yield 'kariricode profile' => ['kariricode/validator'];
        yield 'generic profile' => ['acme/library'];
    }

    #[Test]
    public function invalidProfileIsRejected(): void
    {
        $this->writeComposer(['name' => 'acme/library']);
        file_put_contents($this->tmpDir . '/devkit.php', "<?php return ['quality_profile' => 'unknown'];");
        $this->expectException(ConfigurationException::class);
        $this->detector->detect($this->tmpDir);
    }

    #[Test]
    public function detectDefaultsDockerPhpVersionToTheProjectPhpVersion(): void
    {
        $this->writeComposer(['name' => 'kariricode/validator', 'require' => ['php' => '^8.5']]);

        $docker = $this->detector->detect($this->tmpDir)->docker;

        $this->assertSame('8.5', $docker->phpVersion);
        $this->assertFalse($docker->enabled);
    }

    #[Test]
    public function detectKeepsRootConfigsOffByDefault(): void
    {
        $this->writeComposer(['name' => 'kariricode/normalizer']);
        file_put_contents($this->tmpDir . '/.php-cs-fixer.php', '<?php return [];');

        $this->assertFalse($this->detector->detect($this->tmpDir)->rootConfigs);
    }

    #[Test]
    public function detectReadsTheRootConfigsOptIn(): void
    {
        $this->writeComposer(['name' => 'kariricode/property-inspector']);
        file_put_contents($this->tmpDir . '/devkit.php', "<?php return ['root_configs' => true];");

        $this->assertTrue($this->detector->detect($this->tmpDir)->rootConfigs);
    }

    #[Test]
    public function detectLoadsDockerOverrides(): void
    {
        $this->writeComposer(['name' => 'kariricode/cache']);
        file_put_contents(
            $this->tmpDir . '/devkit.php',
            "<?php return ['docker' => ['enabled' => true, 'services' => ['redis' => 'redis:7-alpine']]];",
        );

        $docker = $this->detector->detect($this->tmpDir)->docker;

        $this->assertTrue($docker->enabled);
        $this->assertSame(['redis' => 'redis:7-alpine'], $docker->services);
    }

    /** @param array<mixed> $data */
    private function writeComposer(array $data): void
    {
        file_put_contents(
            $this->tmpDir . '/composer.json',
            json_encode($data, JSON_PRETTY_PRINT),
        );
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
