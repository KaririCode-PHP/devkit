<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationTraceabilityCoverage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentationTraceabilityCoverage::class)]
final class DocumentationTraceabilityCoverageTest extends TestCase
{
    #[Test]
    public function countsTheTargetsThatAreImplementedAndVerified(): void
    {
        $linked = $this->file('docs/spec/LINKED.md', 'specification');
        $partial = $this->file('docs/spec/PARTIAL.md', 'specification');
        $decision = $this->file('docs/adr/ADR-001.md', 'decision');
        $contract = $this->symbol('Demo\\Contract', 'interface');
        $other = $this->symbol('Demo\\Other', 'interface');
        $implementation = $this->file('src/Service.php', 'implementation');
        $test = $this->file('tests/ServiceTest.php', 'test');
        $links = [
            ['relation' => 'implements', 'from' => $implementation, 'to' => $linked],
            ['relation' => 'verifies', 'from' => $test, 'to' => $linked],
            ['relation' => 'implements', 'from' => $this->symbol('Demo\\Service', 'class'), 'to' => $contract],
            ['relation' => 'verifies', 'from' => $implementation, 'to' => $contract],
            ['relation' => 'implements', 'from' => $this->symbol('Demo\\Mode', 'enum'), 'to' => $other],
            ['relation' => 'implements', 'from' => $this->file('docs/class.md', 'class'), 'to' => $other],
            ['relation' => 'supports', 'from' => $test, 'to' => $other],
            ['relation' => 'verifies', 'from' => $test, 'to' => $other],
            ['relation' => 'implements', 'from' => $implementation, 'to' => [...$partial, 'sha256' => str_repeat('b', 64)]],
            ['relation' => 'specifies', 'from' => $implementation, 'to' => $partial],
            ['relation' => 'implements', 'from' => $implementation, 'to' => $decision],
            ['relation' => 'verifies', 'from' => $test, 'to' => $decision],
        ];
        $coverage = new DocumentationTraceabilityCoverage();

        $report = $coverage->build([$linked, $decision, $partial], [$contract, $other], $links);
        $this->assertSame([
            'schemaVersion' => '1.0',
            'targets' => [
                ['target' => $linked, 'implemented' => true, 'verified' => true],
                ['target' => $partial, 'implemented' => false, 'verified' => false],
                ['target' => $contract, 'implemented' => true, 'verified' => false],
                ['target' => $other, 'implemented' => false, 'verified' => true],
            ],
            'total' => 4,
            'implemented' => 2,
            'verified' => 2,
            'linked' => 1,
            'percentage' => 25.0,
            'issues' => [],
        ], $report);

        $strict = $coverage->build([$linked, $decision, $partial], [$contract, $other], $links, true);
        $this->assertSame([
            'Missing explicit implementation or verification link: docs/spec/PARTIAL.md',
            'Missing explicit implementation or verification link: Demo\\Contract',
            'Missing explicit implementation or verification link: Demo\\Other',
        ], $strict['issues']);
        $this->assertSame(array_diff_key($report, ['issues' => true]), array_diff_key($strict, ['issues' => true]));
        $this->assertSame(33.33, $coverage->build([$linked, $partial], [$other], $links)['percentage']);
    }

    #[Test]
    public function reportsAnEmptyScopeOnlyWhenStrict(): void
    {
        $coverage = new DocumentationTraceabilityCoverage();
        $empty = ['schemaVersion' => '1.0', 'targets' => [], 'total' => 0, 'implemented' => 0, 'verified' => 0, 'linked' => 0, 'percentage' => null, 'issues' => []];
        $sources = [$this->file('docs/adr/ADR-001.md', 'decision')];

        $this->assertSame($empty, $coverage->build($sources, [], []));
        $this->assertSame([...$empty, 'issues' => ['No specification or contract targets in scope.']], $coverage->build($sources, [], [], true));
    }

    /** @return array{kind: string, id: string, path: string, line: ?int, sha256: string, role: string} */
    private function file(string $path, string $role): array
    {
        return ['kind' => 'file', 'id' => $path, 'path' => $path, 'line' => null, 'sha256' => hash('sha256', $path), 'role' => $role];
    }

    /** @return array{kind: string, id: string, path: string, line: ?int, sha256: string, role: string} */
    private function symbol(string $name, string $kind): array
    {
        return ['kind' => 'symbol', 'id' => $name, 'path' => 'src/Service.php', 'line' => 3, 'sha256' => hash('sha256', 'src/Service.php'), 'role' => $kind];
    }
}
