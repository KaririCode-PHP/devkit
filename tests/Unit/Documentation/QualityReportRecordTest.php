<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\AnchorRecord;
use KaririCode\Devkit\Documentation\AnchorReport;
use KaririCode\Devkit\Documentation\ApiCoverage;
use KaririCode\Devkit\Documentation\ApiCoverageRecord;
use KaririCode\Devkit\Documentation\CoverageMinimum;
use KaririCode\Devkit\Documentation\ExampleVerification;
use KaririCode\Devkit\Documentation\ExampleVerificationRecord;
use KaririCode\Devkit\Documentation\GitHead;
use KaririCode\Devkit\Documentation\Inventory;
use KaririCode\Devkit\Documentation\InventoryRecord;
use KaririCode\Devkit\Documentation\KnowledgeSection;
use KaririCode\Devkit\Documentation\LintRecord;
use KaririCode\Devkit\Documentation\LintReport;
use KaririCode\Devkit\Documentation\ObjectFormat;
use KaririCode\Devkit\Documentation\Package;
use KaririCode\Devkit\Documentation\Percentage;
use KaririCode\Devkit\Documentation\ProvenanceRecord;
use KaririCode\Devkit\Documentation\ProvenanceReport;
use KaririCode\Devkit\Documentation\QualityCheck;
use KaririCode\Devkit\Documentation\QualityReport;
use KaririCode\Devkit\Documentation\QualityReportRecord;
use KaririCode\Devkit\ValueObject\GitRevision;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(QualityReportRecord::class)]
#[CoversClass(QualityReport::class)]
#[CoversClass(AnchorRecord::class)]
#[CoversClass(AnchorReport::class)]
#[CoversClass(ApiCoverage::class)]
#[CoversClass(ApiCoverageRecord::class)]
#[CoversClass(ExampleVerification::class)]
#[CoversClass(ExampleVerificationRecord::class)]
#[CoversClass(GitHead::class)]
#[CoversClass(Inventory::class)]
#[CoversClass(InventoryRecord::class)]
#[CoversClass(LintRecord::class)]
#[CoversClass(LintReport::class)]
#[CoversClass(Package::class)]
#[CoversClass(ProvenanceRecord::class)]
#[CoversClass(ProvenanceReport::class)]
#[CoversClass(CoverageMinimum::class)]
#[CoversClass(QualityCheck::class)]
#[CoversClass(Percentage::class)]
#[CoversClass(KnowledgeSection::class)]
final class QualityReportRecordTest extends TestCase
{
    #[Test]
    public function encodesEveryCheckAndNamesTheOnesThatFailed(): void
    {
        $structure = new Inventory(new Package('example/library', '^8.4'), [], ['Missing required source: LICENSE']);
        $lint = new LintReport(2, []);
        $references = new AnchorReport(3, 1, ['README.md:4: unresolved anchor: #missing']);
        $coverage = new ApiCoverage(4, 3, CoverageMinimum::ofOption('--min=80'), [], ['PHPDoc presence is below the requested minimum.']);
        $examples = new ExampleVerification([], false, []);
        $provenance = new ProvenanceReport(new GitHead(GitRevision::from(str_repeat('a', 40)), ObjectFormat::Sha1), 5, ['Uncommitted source: README.md']);
        $checks = [
            'structure' => InventoryRecord::fields($structure),
            'lint' => LintRecord::fields($lint),
            'references' => AnchorRecord::fields($references),
            'coverage' => ApiCoverageRecord::fields($coverage),
            'examples' => ExampleVerificationRecord::fields($examples),
        ];

        $this->assertSame(
            ['schemaVersion' => '1.0', 'passed' => false, 'failed' => ['structure', 'references', 'coverage'], 'checks' => $checks],
            QualityReportRecord::fields(new QualityReport($structure, $lint, $references, $coverage, $examples)),
        );
        $this->assertSame(
            ['schemaVersion' => '1.0', 'passed' => false, 'failed' => ['structure', 'references', 'coverage', 'provenance'], 'checks' => [...$checks, 'provenance' => ProvenanceRecord::fields($provenance)]],
            QualityReportRecord::fields(new QualityReport($structure, $lint, $references, $coverage, $examples, $provenance)),
        );
    }

    #[Test]
    public function passesWhenNoCheckFoundAnIssue(): void
    {
        $report = new QualityReport(
            new Inventory(new Package('example/library', '^8.4'), [], []),
            new LintReport(1, []),
            new AnchorReport(0, 0, []),
            new ApiCoverage(0, 0, null, [], []),
            new ExampleVerification([], true, []),
            new ProvenanceReport(new GitHead(GitRevision::from(str_repeat('b', 64)), ObjectFormat::Sha256), 5, []),
        );

        $this->assertSame([], $report->failed);
        $this->assertTrue(QualityReportRecord::fields($report)['passed']);
    }
}
