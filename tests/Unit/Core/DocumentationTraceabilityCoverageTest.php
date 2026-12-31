<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationTraceabilityCoverage;
use KaririCode\Devkit\Documentation\Endpoint;
use KaririCode\Devkit\Documentation\EndpointRecord;
use KaririCode\Devkit\Documentation\Percentage;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\Documentation\SymbolKind;
use KaririCode\Devkit\Documentation\Traceability;
use KaririCode\Devkit\Documentation\TraceabilityCoverage;
use KaririCode\Devkit\Documentation\TraceabilityCoverageRecord;
use KaririCode\Devkit\Documentation\TraceLink;
use KaririCode\Devkit\Documentation\TraceRelation;
use KaririCode\Devkit\Documentation\TraceTarget;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentationTraceabilityCoverage::class)]
#[CoversClass(Endpoint::class)]
#[CoversClass(TraceabilityCoverage::class)]
#[CoversClass(TraceabilityCoverageRecord::class)]
#[CoversClass(TraceTarget::class)]
#[CoversClass(EndpointRecord::class)]
#[CoversClass(Traceability::class)]
#[CoversClass(TraceLink::class)]
#[CoversClass(Percentage::class)]
final class DocumentationTraceabilityCoverageTest extends TestCase
{
    #[Test]
    public function countsTheTargetsThatAreImplementedAndVerified(): void
    {
        $linked = $this->file('docs/spec/LINKED.md', SourceRole::Specification);
        $partial = $this->file('docs/spec/PARTIAL.md', SourceRole::Specification);
        $decision = $this->file('docs/adr/ADR-001.md', SourceRole::Decision);
        $contract = $this->symbol('Demo\\Contract', SymbolKind::Interface);
        $other = $this->symbol('Demo\\Other', SymbolKind::Interface);
        $implementation = $this->file('src/Service.php', SourceRole::Implementation);
        $test = $this->file('tests/ServiceTest.php', SourceRole::Test);
        $links = [
            new TraceLink(TraceRelation::Implements, $implementation, $linked),
            new TraceLink(TraceRelation::Verifies, $test, $linked),
            new TraceLink(TraceRelation::Implements, $this->symbol('Demo\\Service', SymbolKind::Class_), $contract),
            new TraceLink(TraceRelation::Verifies, $implementation, $contract),
            new TraceLink(TraceRelation::Implements, $this->symbol('Demo\\Mode', SymbolKind::Enum), $other),
            new TraceLink(TraceRelation::Implements, $this->file('docs/class.md', SourceRole::Document), $other),
            new TraceLink(TraceRelation::Supports, $test, $other),
            new TraceLink(TraceRelation::Verifies, $test, $other),
            new TraceLink(TraceRelation::Implements, $implementation, new Endpoint($partial->id, $partial->path, null, Sha256::of('other bytes'), SourceRole::Specification)),
            new TraceLink(TraceRelation::Specifies, $implementation, $partial),
            new TraceLink(TraceRelation::Implements, $implementation, $decision),
            new TraceLink(TraceRelation::Verifies, $test, $decision),
        ];
        $coverage = new DocumentationTraceabilityCoverage();

        $traceability = new Traceability(Sha256::of('manifest'), [$linked, $decision, $partial], [$contract, $other], $links, ['Link 7: duplicate link.']);

        $report = TraceabilityCoverageRecord::fields($coverage->build($traceability));
        $this->assertSame([
            'schemaVersion' => '1.0',
            'targets' => [
                ['target' => EndpointRecord::fields($linked), 'implemented' => true, 'verified' => true],
                ['target' => EndpointRecord::fields($partial), 'implemented' => false, 'verified' => false],
                ['target' => EndpointRecord::fields($contract), 'implemented' => true, 'verified' => false],
                ['target' => EndpointRecord::fields($other), 'implemented' => false, 'verified' => true],
            ],
            'total' => 4,
            'implemented' => 2,
            'verified' => 2,
            'linked' => 1,
            'percentage' => 25.0,
            'issues' => ['Link 7: duplicate link.'],
        ], $report);

        $strict = TraceabilityCoverageRecord::fields($coverage->build($traceability, true));
        $this->assertSame([
            'Link 7: duplicate link.',
            'Missing explicit implementation or verification link: docs/spec/PARTIAL.md',
            'Missing explicit implementation or verification link: Demo\\Contract',
            'Missing explicit implementation or verification link: Demo\\Other',
        ], $strict['issues']);
        $this->assertSame(array_diff_key($report, ['issues' => true]), array_diff_key($strict, ['issues' => true]));
        $this->assertSame(33.33, $coverage->build(new Traceability(Sha256::of('manifest'), [$linked, $partial], [$other], $links, []))->percentage?->value);
        $this->assertSame(66.67, $coverage->build(new Traceability(Sha256::of('manifest'), [$linked, $linked, $partial], [], $links, []))->percentage?->value);
    }

    #[Test]
    public function reportsAnEmptyScopeOnlyWhenStrict(): void
    {
        $coverage = new DocumentationTraceabilityCoverage();
        $empty = ['schemaVersion' => '1.0', 'targets' => [], 'total' => 0, 'implemented' => 0, 'verified' => 0, 'linked' => 0, 'percentage' => null, 'issues' => []];
        $traceability = new Traceability(null, [$this->file('docs/adr/ADR-001.md', SourceRole::Decision)], [], [], []);

        $this->assertSame($empty, TraceabilityCoverageRecord::fields($coverage->build($traceability)));
        $this->assertSame([...$empty, 'issues' => ['No specification or contract targets in scope.']], TraceabilityCoverageRecord::fields($coverage->build($traceability, true)));
    }

    private function file(string $path, SourceRole $role): Endpoint
    {
        return new Endpoint($path, $path, null, Sha256::of($path), $role);
    }

    private function symbol(string $name, SymbolKind $kind): Endpoint
    {
        return new Endpoint($name, 'src/Service.php', 3, Sha256::of('src/Service.php'), $kind);
    }
}
