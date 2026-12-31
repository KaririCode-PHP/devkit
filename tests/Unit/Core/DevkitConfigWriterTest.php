<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DevkitConfig;
use KaririCode\Devkit\Core\DevkitConfigChange;
use KaririCode\Devkit\Core\DevkitConfigWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DevkitConfigWriter::class)]
#[UsesClass(DevkitConfig::class)]
final class DevkitConfigWriterTest extends TestCase
{
    private string $root;
    private DevkitConfigWriter $writer;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/devkit_writer_test_' . bin2hex(random_bytes(8));
        mkdir($this->root, 0o777, true);
        $this->writer = new DevkitConfigWriter();
    }

    protected function tearDown(): void
    {
        @unlink($this->root . '/devkit.php');
        rmdir($this->root);
    }

    #[Test]
    public function writesAMinimalFileWhenNoneExists(): void
    {
        $this->assertSame(DevkitConfigChange::InPlace, $this->writer->addTools($this->root, ['mockery/mockery' => '^1.6', 'infection/infection' => '^0.29']));

        $config = new DevkitConfig($this->root);

        $this->assertSame(['infection/infection' => '^0.29', 'mockery/mockery' => '^1.6'], $config->toolVersions());
        $this->assertStringStartsWith("<?php\n\ndeclare(strict_types=1);", (string) file_get_contents($this->root . '/devkit.php'));
    }

    #[Test]
    public function insertsToolsIntoAnExistingFileWithoutThem(): void
    {
        file_put_contents($this->root . '/devkit.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            return [
                'phpstan_level' => 8,
                // 'tools' => [],
            ];

            PHP);

        $this->assertSame(DevkitConfigChange::InPlace, $this->writer->addTools($this->root, ['mockery/mockery' => '^1.6']));

        $config = new DevkitConfig($this->root);

        $this->assertSame(8, $config->int('phpstan_level', 9));
        $this->assertSame(['mockery/mockery' => '^1.6'], $config->toolVersions());
        $this->assertStringContainsString("// 'tools' => [],", (string) file_get_contents($this->root . '/devkit.php'));
    }

    #[Test]
    public function acceptsAnExistingToolsKeyThatAlreadyListsThePackages(): void
    {
        $original = "<?php\n\nreturn ['tools' => ['mockery/mockery' => '^1.6']];\n";
        file_put_contents($this->root . '/devkit.php', $original);

        $this->assertSame(DevkitConfigChange::InPlace, $this->writer->addTools($this->root, ['mockery/mockery' => '^1.5']));
        $this->assertSame($original, file_get_contents($this->root . '/devkit.php'));
    }

    #[Test]
    public function refusesToRewriteAnExistingToolsKey(): void
    {
        $original = "<?php\n\nreturn ['tools' => ['phpunit' => '^12.5']];\n";
        file_put_contents($this->root . '/devkit.php', $original);

        $this->assertSame(DevkitConfigChange::LeftToTheUser, $this->writer->addTools($this->root, ['mockery/mockery' => '^1.6']));
        $this->assertSame($original, file_get_contents($this->root . '/devkit.php'));
    }

    #[Test]
    public function refusesFilesItCannotParseOrPatch(): void
    {
        file_put_contents($this->root . '/devkit.php', "<?php\n\nreturn 'not an array';\n");
        $this->assertSame(DevkitConfigChange::LeftToTheUser, $this->writer->addTools($this->root, ['mockery/mockery' => '^1.6']));

        file_put_contents($this->root . '/devkit.php', "<?php\n\nreturn array('phpstan_level' => 8);\n");
        $this->assertSame(DevkitConfigChange::LeftToTheUser, $this->writer->addTools($this->root, ['mockery/mockery' => '^1.6']));
    }

    #[Test]
    public function leavesAFileThatDoesNotLoadUntouched(): void
    {
        foreach (["<?php\n\nreturn [\n", "<?php\n\nthrow new RuntimeException('Broken.');\n", "<?php\n\nreturn 'not an array';\n"] as $original) {
            file_put_contents($this->root . '/devkit.php', $original);

            $this->assertSame(DevkitConfigChange::LeftToTheUser, $this->writer->enableRootConfigs($this->root));
            $this->assertSame(DevkitConfigChange::LeftToTheUser, $this->writer->addTools($this->root, ['mockery/mockery' => '^1.6']));
            $this->assertSame($original, file_get_contents($this->root . '/devkit.php'));
        }
    }

    #[Test]
    public function enableRootConfigsWritesAMinimalFile(): void
    {
        $this->assertSame(DevkitConfigChange::InPlace, $this->writer->enableRootConfigs($this->root));

        $this->assertTrue(new DevkitConfig($this->root)->bool('root_configs', false));
    }

    #[Test]
    public function enableRootConfigsKeepsTheExistingKeys(): void
    {
        file_put_contents($this->root . '/devkit.php', "<?php\n\nreturn [\n    'tools' => ['mockery/mockery' => '^1.6'],\n];\n");

        $this->assertSame(DevkitConfigChange::InPlace, $this->writer->enableRootConfigs($this->root));

        $config = new DevkitConfig($this->root);

        $this->assertTrue($config->bool('root_configs', false));
        $this->assertSame(['mockery/mockery' => '^1.6'], $config->toolVersions());
    }

    #[Test]
    public function enableRootConfigsRespectsAnExplicitValue(): void
    {
        file_put_contents($this->root . '/devkit.php', "<?php\n\nreturn ['root_configs' => true];\n");
        $this->assertSame(DevkitConfigChange::InPlace, $this->writer->enableRootConfigs($this->root));

        $disabled = "<?php\n\nreturn ['root_configs' => false];\n";
        file_put_contents($this->root . '/devkit.php', $disabled);

        $this->assertSame(DevkitConfigChange::LeftToTheUser, $this->writer->enableRootConfigs($this->root));
        $this->assertSame($disabled, file_get_contents($this->root . '/devkit.php'));
    }

    #[Test]
    public function nothingToAddIsASuccess(): void
    {
        $this->assertSame(DevkitConfigChange::InPlace, $this->writer->addTools($this->root, []));
        $this->assertFileDoesNotExist($this->root . '/devkit.php');
    }
}
