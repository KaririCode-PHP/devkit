<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\AssuranceControl;
use KaririCode\Devkit\Core\AssuranceStatus;
use KaririCode\Devkit\Core\ControlReason;
use KaririCode\Devkit\Core\ReportFile;
use KaririCode\Devkit\ValueObject\QualityTool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AssuranceControl::class)]
#[CoversClass(AssuranceStatus::class)]
#[CoversClass(ControlReason::class)]
#[CoversClass(ReportFile::class)]
final class AssuranceControlTest extends TestCase
{
    #[Test]
    public function theControlsAreInTheOrderOfARun(): void
    {
        $this->assertSame(
            ['style', 'static-analysis', 'tests', 'mutation', 'complexity', 'performance', 'architecture', 'documentation', 'dependencies', 'secrets', 'security-scan'],
            array_column(AssuranceControl::cases(), 'value'),
        );
        $this->assertCount(\count(AssuranceControl::cases()), iterator_to_array(self::controls()));
    }

    /** @return iterable<string, array{AssuranceControl, string, list<string>, list<QualityTool>, list<int>, bool, list<ReportFile>}> The control, its category, command, runners, finding statuses, whether it stays on the host, and its reports */
    public static function controls(): iterable
    {
        yield 'style' => [AssuranceControl::Style, 'quality', ['cs:fix', '--check'], [QualityTool::CsFixer], [4, 8, 12], false, []];
        yield 'static analysis' => [AssuranceControl::StaticAnalysis, 'quality', ['analyse'], [QualityTool::PhpStan, QualityTool::Psalm], [1, 2], false, []];
        yield 'tests' => [AssuranceControl::Tests, 'quality', ['test'], [QualityTool::PhpUnit], [1, 2], false, []];
        yield 'mutation' => [AssuranceControl::Mutation, 'quality', ['run', 'infection'], [], [1], false, []];
        yield 'complexity' => [AssuranceControl::Complexity, 'complexity', ['complexity'], [], [1], false, []];
        yield 'performance' => [AssuranceControl::Performance, 'performance', ['perf:audit', '--json'], [], [1], false, [ReportFile::PerformanceEvidence, ReportFile::PerformanceSarif]];
        yield 'architecture' => [AssuranceControl::Architecture, 'architecture', ['docs:architecture'], [], [1], true, [ReportFile::Architecture]];
        yield 'documentation' => [AssuranceControl::Documentation, 'documentation', ['docs:export'], [], [1], true, [ReportFile::Knowledge]];
        yield 'dependencies' => [AssuranceControl::Dependencies, 'security', ['security'], [QualityTool::ComposerAudit], [1, 2, 3], false, []];
        yield 'secrets' => [AssuranceControl::Secrets, 'security', ['secret:scan'], [], [1], false, []];
        yield 'security scan' => [AssuranceControl::SecurityScan, 'security', ['security:scan'], [], [1], true, [ReportFile::SecurityEvidence, ReportFile::SecuritySarif]];
    }

    /**
     * @param list<string>     $command
     * @param list<QualityTool> $runners
     * @param list<int>        $findings
     * @param list<ReportFile> $reports
     */
    #[Test]
    #[DataProvider('controls')]
    public function everyControlSaysHowItIsRunAndJudged(AssuranceControl $control, string $category, array $command, array $runners, array $findings, bool $hostOnly, array $reports): void
    {
        $this->assertSame($category, $control->category());
        $this->assertSame($command, $control->command());
        $this->assertSame($runners, $control->runners());
        $this->assertSame($findings, $control->findingStatuses());
        $this->assertSame($hostOnly, $control->isHostOnly());
        $this->assertSame($reports, $control->reports());
    }

    #[Test]
    public function aReportIsWhatTheCommandPrintsOrTheFileOneOfItsOptionsNames(): void
    {
        $options = [];
        foreach (ReportFile::cases() as $file) {
            $options[$file->value] = $file->option();
        }

        $this->assertSame([
            'security-evidence.json' => '--json',
            'security.sarif' => '--sarif',
            'performance-evidence.json' => null,
            'performance.sarif' => '--sarif',
            'architecture.json' => null,
            'knowledge.json' => null,
        ], $options);
    }

    #[Test]
    public function everyReasonBelongsToOneStatusAndIsExplained(): void
    {
        $reasons = [];
        foreach (ControlReason::cases() as $reason) {
            $reasons[$reason->value] = [$reason->status(), $reason->note()];
        }

        $this->assertSame([
            'completed' => [AssuranceStatus::Passed, ''],
            'findings' => [AssuranceStatus::Failed, 'the command reported findings'],
            'tool-not-installed' => [AssuranceStatus::Unavailable, 'a tool of this control is not installed'],
            'inputs-not-supplied' => [AssuranceStatus::Unavailable, 'needs the declared source and the four --security options'],
            'unexpected-exit-status' => [AssuranceStatus::Error, 'the command did not complete'],
            'report-not-admitted' => [AssuranceStatus::Error, 'the command gave no admissible report'],
            'report-not-written' => [AssuranceStatus::Error, 'a report of the command was not written'],
        ], $reasons);
    }

    #[Test]
    public function onlyACommandThatRanToItsEndIsCompleted(): void
    {
        $this->assertTrue(AssuranceStatus::Passed->isCompleted());
        $this->assertTrue(AssuranceStatus::Failed->isCompleted());
        $this->assertFalse(AssuranceStatus::Unavailable->isCompleted());
        $this->assertFalse(AssuranceStatus::Error->isCompleted());
    }
}
