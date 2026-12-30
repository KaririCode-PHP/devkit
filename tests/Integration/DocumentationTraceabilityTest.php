<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\DocumentationTraceabilityCommand;
use KaririCode\Devkit\Core\DocumentationTraceability;
use KaririCode\Devkit\Documentation\TraceLinkProblem;
use KaririCode\Devkit\Exception\InvalidDocumentationCommandArgumentsException;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationTraceabilityCommand::class)]
#[CoversClass(DocumentationTraceability::class)]
#[CoversClass(TraceLinkProblem::class)]
#[CoversClass(InvalidDocumentationCommandArgumentsException::class)]
final class DocumentationTraceabilityTest extends KcodeTestCase
{
    #[Test]
    public function resolvesExplicitLinksWithEvidenceAndRejectsUnresolvedTargets(): void
    {
        mkdir($this->projectRoot . '/docs/spec', 0o700, true);
        mkdir($this->projectRoot . '/docs/adr', 0o700);
        mkdir($this->projectRoot . '/docs/quality', 0o700);
        file_put_contents($this->projectRoot . '/docs/spec/SPEC-001.md', '# Specification');
        file_put_contents($this->projectRoot . '/docs/adr/ADR-001.md', '# Decision');
        file_put_contents($this->projectRoot . '/docs/quality/report.json', '{}');
        file_put_contents($this->projectRoot . '/tests/Unit/ServiceTest.php', '<?php class ServiceTest {}');
        file_put_contents($this->projectRoot . '/src/Service.php', '<?php namespace Demo; interface Contract {} class Service implements Contract {}');

        $result = $this->kcode(['docs:traceability']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($report['configured']);
        $this->assertSame(['Demo\\Contract'], array_column($report['contracts'], 'id'));
        $this->assertSame(1, $this->kcode(['docs:traceability', '--require-manifest'])['exitCode']);

        $manifest = [
            'schemaVersion' => '1.0',
            'links' => [
                ['relation' => 'implements', 'from' => ['kind' => 'symbol', 'id' => 'demo\\service'], 'to' => ['kind' => 'file', 'id' => 'docs/spec/SPEC-001.md']],
                ['relation' => 'verifies', 'from' => ['kind' => 'file', 'id' => 'tests/Unit/ServiceTest.php'], 'to' => ['kind' => 'symbol', 'id' => 'Demo\\Contract']],
                ['relation' => 'decides', 'from' => ['kind' => 'file', 'id' => 'docs/adr/ADR-001.md'], 'to' => ['kind' => 'file', 'id' => 'docs/spec/SPEC-001.md']],
                ['relation' => 'supports', 'from' => ['kind' => 'file', 'id' => 'docs/quality/report.json'], 'to' => ['kind' => 'file', 'id' => 'tests/Unit/ServiceTest.php']],
            ],
        ];
        $path = $this->projectRoot . '/docs/traceability.json';
        file_put_contents($path, json_encode($manifest, JSON_THROW_ON_ERROR));
        $result = $this->kcode(['docs:traceability', '--require-manifest']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($report['configured']);
        $this->assertSame(hash_file('sha256', $path), $report['manifestSha256']);
        $this->assertCount(4, $report['links']);
        $this->assertSame('Demo\\Service', $report['links'][0]['from']['id']);
        $this->assertSame('src/Service.php', $report['links'][0]['from']['path']);
        $this->assertSame(1, $report['links'][0]['from']['line']);
        $this->assertSame(hash_file('sha256', $this->projectRoot . '/src/Service.php'), $report['links'][0]['from']['sha256']);
        $this->assertSame('specification', $report['links'][0]['to']['role']);
        $this->assertSame($result['stdout'], $this->kcode(['docs:traceability', '--require-manifest'])['stdout']);

        $manifest['links'][] = $manifest['links'][0];
        $manifest['links'][] = ['relation' => 'supports', 'from' => ['kind' => 'file', 'id' => '../outside'], 'to' => ['kind' => 'symbol', 'id' => 'Demo\\Service']];
        file_put_contents($path, json_encode($manifest, JSON_THROW_ON_ERROR));
        $result = $this->kcode(['docs:traceability']);
        $this->assertSame(1, $result['exitCode']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(4, $report['links']);
        $this->assertSame(['Link 5: duplicate link.', 'Link 6: unresolved or ambiguous endpoint.'], $report['issues']);
    }

    #[Test]
    public function printsItsUsageAndPurpose(): void
    {
        $result = $this->kcode(['docs:traceability', '--help']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame("Usage: kcode docs:traceability [--require-manifest]\n\nVerify explicit documentation links and source identities (host, JSON)\n", $result['stdout']);
    }

    #[Test]
    public function refusesAnArgumentItDoesNotTake(): void
    {
        $result = $this->kcode(['docs:traceability', '--strict']);

        $this->assertSame(1, $result['exitCode']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString('Expected --require-manifest or no arguments.', $result['stderr']);
    }
}
