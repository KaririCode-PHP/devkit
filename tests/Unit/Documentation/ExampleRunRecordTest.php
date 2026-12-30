<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\CodeExample;
use KaririCode\Devkit\Documentation\ExampleOutcome;
use KaririCode\Devkit\Documentation\ExampleRunRecord;
use KaririCode\Devkit\Documentation\ExampleRunReport;
use KaririCode\Devkit\Documentation\ExampleRunStatus;
use KaririCode\Devkit\Documentation\ExampleStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExampleRunRecord::class)]
#[CoversClass(ExampleRunReport::class)]
#[CoversClass(ExampleRunStatus::class)]
#[CoversClass(CodeExample::class)]
#[CoversClass(ExampleOutcome::class)]
final class ExampleRunRecordTest extends TestCase
{
    #[Test]
    public function encodesTheOutcomeOfEachExampleAndTheirSummary(): void
    {
        $report = new ExampleRunReport([
            new ExampleOutcome(new CodeExample('README.md', 4, 'echo 1;', true), ExampleStatus::Passed, 0, 0.25),
            new ExampleOutcome(new CodeExample('README.md', 9, 'exit(3);', true), ExampleStatus::Failed, 3, 0.5, 'README.md:9'),
            new ExampleOutcome(new CodeExample('docs/guide.md', 3, 'sleep(9);', true), ExampleStatus::Timeout, 124, 1.0, 'stopped'),
            new ExampleOutcome(new CodeExample('docs/guide.md', 8, '// illustrative', false), ExampleStatus::Skipped),
        ], 30);

        $this->assertSame([
            'schemaVersion' => '1.0',
            'status' => 'failed',
            'message' => '',
            'timeoutSeconds' => 30,
            'summary' => ['examples' => 4, 'run' => 3, 'skipped' => 1, 'passed' => 1, 'failed' => 2],
            'examples' => [
                ['path' => 'README.md', 'line' => 4, 'status' => 'passed', 'exitCode' => 0, 'elapsedSeconds' => 0.25, 'output' => ''],
                ['path' => 'README.md', 'line' => 9, 'status' => 'failed', 'exitCode' => 3, 'elapsedSeconds' => 0.5, 'output' => 'README.md:9'],
                ['path' => 'docs/guide.md', 'line' => 3, 'status' => 'timeout', 'exitCode' => 124, 'elapsedSeconds' => 1.0, 'output' => 'stopped'],
                ['path' => 'docs/guide.md', 'line' => 8, 'status' => 'skipped', 'exitCode' => null, 'elapsedSeconds' => 0.0, 'output' => ''],
            ],
        ], ExampleRunRecord::fields($report));
    }

    #[Test]
    public function aRunIsIncompleteBeforeItFailsAndFailsBeforeItPasses(): void
    {
        $example = new CodeExample('README.md', 4, 'echo 1;', true);
        $incomplete = new ExampleOutcome($example, ExampleStatus::Incomplete, 127);
        $failed = new ExampleOutcome($example, ExampleStatus::Failed, 1);
        $passed = new ExampleOutcome($example, ExampleStatus::Passed, 0);
        $skipped = new ExampleOutcome($example, ExampleStatus::Skipped);

        $this->assertSame(ExampleRunStatus::Incomplete, new ExampleRunReport([$passed, $failed, $incomplete], 30)->status);
        $this->assertSame(ExampleRunStatus::Incomplete, new ExampleRunReport([], 30, 'The run could not start.')->status);
        $this->assertSame(ExampleRunStatus::Failed, new ExampleRunReport([$passed, $failed, $skipped], 30)->status);
        $this->assertSame(ExampleRunStatus::Passed, new ExampleRunReport([$passed, $skipped], 30)->status);
        $this->assertSame(ExampleRunStatus::Passed, new ExampleRunReport([], 30)->status);
    }

    #[Test]
    public function eachResultHasItsExitStatus(): void
    {
        $this->assertSame([0, 1, 2], array_map(static fn(ExampleRunStatus $status): int => $status->exitCode(), ExampleRunStatus::cases()));
    }
}
