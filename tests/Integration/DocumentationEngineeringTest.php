<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\DocumentationEngineeringCommand;
use KaririCode\Devkit\Core\DocumentationEvidenceIntegrity;
use KaririCode\Devkit\Core\DocumentationTraceabilityCoverage;
use KaririCode\Devkit\Exception\InvalidDocumentationCommandArgumentsException;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationEngineeringCommand::class)]
#[CoversClass(DocumentationEvidenceIntegrity::class)]
#[CoversClass(DocumentationTraceabilityCoverage::class)]
#[CoversClass(InvalidDocumentationCommandArgumentsException::class)]
final class DocumentationEngineeringTest extends KcodeTestCase
{
    #[Test]
    public function measuresExplicitTraceabilityAndGatesMissingLinks(): void
    {
        mkdir($this->projectRoot . '/docs/spec', 0o700, true);
        file_put_contents($this->projectRoot . '/docs/spec/SPEC.md', '# Specification');
        file_put_contents($this->projectRoot . '/src/Service.php', '<?php interface Contract {} class Service implements Contract {}');
        file_put_contents($this->projectRoot . '/tests/Unit/ServiceTest.php', '<?php class ServiceTest {}');
        $manifest = ['schemaVersion' => '1.0', 'links' => []];
        foreach ([['kind' => 'file', 'id' => 'docs/spec/SPEC.md'], ['kind' => 'symbol', 'id' => 'Contract']] as $target) {
            $manifest['links'][] = ['relation' => 'implements', 'from' => ['kind' => 'symbol', 'id' => 'Service'], 'to' => $target];
            $manifest['links'][] = ['relation' => 'verifies', 'from' => ['kind' => 'file', 'id' => 'tests/Unit/ServiceTest.php'], 'to' => $target];
        }
        $path = $this->projectRoot . '/docs/traceability.json';
        file_put_contents($path, json_encode($manifest, JSON_THROW_ON_ERROR));
        $result = $this->kcode(['docs:traceability:coverage', '--strict']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(2, $report['linked']);
        $this->assertSame(100, $report['percentage']);
        array_pop($manifest['links']);
        file_put_contents($path, json_encode($manifest, JSON_THROW_ON_ERROR));
        $result = $this->kcode(['docs:traceability:coverage', '--strict']);
        $this->assertSame(1, $result['exitCode']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $report['linked']);
        $this->assertSame(50, $report['percentage']);
    }

    #[Test]
    public function verifiesPinnedEvidenceAndRejectsMutation(): void
    {
        mkdir($this->projectRoot . '/docs/quality', 0o700, true);
        $evidence = $this->projectRoot . '/docs/quality/report.json';
        file_put_contents($evidence, '{}');
        $this->assertSame(1, $this->kcode(['docs:evidence:verify', '--strict'])['exitCode']);
        file_put_contents($this->projectRoot . '/docs/evidence-manifest.json', json_encode([
            'schemaVersion' => '1.0',
            'artifacts' => [['path' => 'docs/quality/report.json', 'sha256' => hash('sha256', '{}')]],
        ], JSON_THROW_ON_ERROR));
        $result = $this->kcode(['docs:evidence:verify', '--strict']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame(1, json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR)['checked']);
        file_put_contents($evidence, '{"changed":true}');
        $result = $this->kcode(['docs:evidence:verify', '--strict']);
        $this->assertSame(1, $result['exitCode']);
        $this->assertStringContainsString('Evidence digest mismatch', $result['stdout']);
    }

    #[Test]
    public function eachCommandPrintsItsUsageAndPurpose(): void
    {
        $helps = [
            'docs:traceability:coverage' => "Usage: kcode docs:traceability:coverage [--strict]\n\nMeasure explicit implementation and verification links (host, JSON)\n",
            'docs:evidence:verify' => "Usage: kcode docs:evidence:verify [--strict]\n\nVerify pinned evidence digests (host, JSON)\n",
        ];

        foreach ($helps as $command => $help) {
            $result = $this->kcode([$command, '--help']);

            $this->assertSame(0, $result['exitCode'], $result['stderr']);
            $this->assertSame($help, $result['stdout'], $command);
        }
    }

    #[Test]
    public function eachCommandRefusesAnArgumentItDoesNotTake(): void
    {
        foreach ([['docs:traceability:coverage', '--all'], ['docs:evidence:verify', '--strict', '--strict']] as $arguments) {
            $result = $this->kcode($arguments);

            $this->assertSame(1, $result['exitCode'], implode(' ', $arguments));
            $this->assertSame('', $result['stdout']);
            $this->assertStringContainsString('Expected --strict or no arguments.', $result['stderr']);
        }
    }
}
