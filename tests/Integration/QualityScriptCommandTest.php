<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\QualityScriptCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(QualityScriptCommand::class)]
final class QualityScriptCommandTest extends KcodeTestCase
{
    #[Test]
    public function secretScanUsesTheProjectRootAndPropagatesFailures(): void
    {
        $result = $this->kcode(['secret:scan', '--self-test']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);

        $result = $this->kcode(['secret:scan'], $this->projectRoot . '/src');
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);

        $fixture = 'AKIA' . str_repeat('A', 16);
        file_put_contents($this->projectRoot . '/fixture.env', 'AWS_KEY=' . $fixture . "\n");
        $result = $this->kcode(['secret:scan'], $this->projectRoot . '/src');
        $this->assertSame(1, $result['exitCode']);
        $this->assertStringContainsString('fixture.env:1: AWS access key id', $result['stderr']);
        $this->assertStringNotContainsString($fixture, $result['stdout'] . $result['stderr']);
    }

    #[Test]
    public function secretScanOrdersFindingsAndEscapesDiagnosticPaths(): void
    {
        $fixture = 'AKIA' . str_repeat('B', 16);
        file_put_contents($this->projectRoot . '/z.env', $fixture);
        file_put_contents($this->projectRoot . "/a\nforged.env", $fixture);

        $result = $this->kcode(['secret:scan']);
        $this->assertSame(1, $result['exitCode']);
        $this->assertStringContainsString('a\\nforged.env:1: AWS access key id', $result['stderr']);
        $this->assertStringNotContainsString("a\nforged.env", $result['stderr']);
        $this->assertStringNotContainsString($fixture, $result['stderr']);
        $this->assertLessThan(
            strpos($result['stderr'], 'z.env:1: AWS access key id'),
            strpos($result['stderr'], 'a\\nforged.env:1: AWS access key id'),
        );
    }

    #[Test]
    public function sbomPreservesRuntimeScopeAndDeduplicatesTheSamePackageVersion(): void
    {
        $runtime = ['name' => 'vendor/library', 'version' => 'v1.0.0', 'license' => ['MIT']];
        $tool = ['name' => 'vendor/tool', 'version' => '2.0.0'];
        mkdir($this->projectRoot . '/.kcode', 0o700);
        file_put_contents($this->projectRoot . '/composer.lock', json_encode(
            ['packages' => [$runtime], 'packages-dev' => [$tool]],
            JSON_THROW_ON_ERROR,
        ));
        file_put_contents($this->projectRoot . '/.kcode/composer.lock', json_encode(
            ['packages' => [$runtime, $tool], 'packages-dev' => []],
            JSON_THROW_ON_ERROR,
        ));

        $result = $this->kcode(['sbom', 'report.json']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $document = json_decode((string) file_get_contents($this->projectRoot . '/report.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($document);
        $this->assertSame('1.5', $document['specVersion']);
        $components = $document['components'];
        $this->assertIsArray($components);
        $this->assertCount(2, $components);
        $this->assertSame(['required', 'excluded'], array_column($components, 'scope'));
        $this->assertSame(['pkg:composer/vendor/library@1.0.0', 'pkg:composer/vendor/tool@2.0.0'], array_column($components, 'bom-ref'));
    }

    #[Test]
    public function missingInputOrUnwritableDestinationFailsClosed(): void
    {
        $this->assertNotSame(0, $this->kcode(['sbom'])['exitCode']);
        file_put_contents($this->projectRoot . '/composer.lock', '{"packages":[],"packages-dev":[]}');
        $this->assertNotSame(0, $this->kcode(['sbom', 'missing/report.json'])['exitCode']);
    }

    #[Test]
    public function dockerUsesAMaterializedScriptInTheMountedProject(): void
    {
        $this->markContainerRunning();
        $result = $this->kcode(['secret:scan', '--self-test', '--docker']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString($this->execOptions() . ' php ' . $this->projectRoot . '/.kcode/kcode-quality-', $this->dockerCalls());
        $this->assertSame([], glob($this->projectRoot . '/.kcode/kcode-quality-*'));
    }

    #[Test]
    public function complexityRejectsMissingAndStaleBaselines(): void
    {
        // Use the installed development autoloader, not the fake Composer stub.
        $autoload = \dirname(__DIR__, 2) . '/vendor/autoload.php';
        mkdir($this->projectRoot . '/.kcode/vendor', 0o700, true);
        file_put_contents($this->projectRoot . '/.kcode/vendor/autoload.php', '<?php require ' . var_export($autoload, true) . ';');
        file_put_contents($this->projectRoot . '/src/Example.php', '<?php final class Example { public function ok(): void {} }');
        $environment = ['KCODE_NO_PROVISION' => '1'];
        $result = $this->kcode(['complexity', 'src'], environment: $environment);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);

        $this->assertNotSame(0, $this->kcode(['complexity', 'src', 'missing.json'], environment: $environment)['exitCode']);
        file_put_contents($this->projectRoot . '/baseline.json', '{"parameters":{"Example::ok":"obsolete"}}');
        $result = $this->kcode(['complexity', 'src', 'baseline.json'], environment: $environment);
        $this->assertSame(1, $result['exitCode']);
        $this->assertStringContainsString('baseline accepts a parameters breach that no longer exists', $result['stderr']);
    }
}
