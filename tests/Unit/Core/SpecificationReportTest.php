<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\CheckOutcome;
use KaririCode\Devkit\Core\ComponentRepository;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Core\SpecificationExitStatus;
use KaririCode\Devkit\Core\SpecificationReport;
use KaririCode\Devkit\Core\SpecificationReportRecord;
use KaririCode\Devkit\Core\SpecificationResult;
use KaririCode\Devkit\Core\SpecificationStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpecificationReport::class)]
#[CoversClass(SpecificationReportRecord::class)]
#[CoversClass(SpecificationResult::class)]
#[CoversClass(SpecificationExitStatus::class)]
final class SpecificationReportTest extends TestCase
{
    private string $directory;
    private Specification $specification;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/kcode_report_' . bin2hex(random_bytes(8));
        $manifest = SpecificationFixture::manifest();
        $manifest['rules']['security']['exitStatus'] = ['passed' => 10, 'failed' => 11, 'incomplete' => 12];
        $this->specification = SpecificationFixture::load($this->directory, $manifest);
    }

    protected function tearDown(): void
    {
        SpecificationFixture::remove($this->directory);
    }

    /** @param list<SpecificationResult> $results */
    #[Test]
    #[DataProvider('outcomes')]
    public function decidesTheOutcomeAndTheExitStatusTheSpecificationGivesIt(array $results, CheckOutcome $outcome, int $exitCode): void
    {
        $report = new SpecificationReport($this->specification, null, $results);

        $this->assertSame([$outcome, $exitCode], [$report->outcome(), $report->exitCode()]);
    }

    /** @return iterable<string, array{list<SpecificationResult>, CheckOutcome, int}> */
    public static function outcomes(): iterable
    {
        $passed = SpecificationResult::passed('phpstan', 'level max');
        $warning = SpecificationResult::warning('spec', 'not declared');
        $failed = SpecificationResult::failed('psalm', 'no baseline is allowed');
        $incomplete = SpecificationResult::incomplete('phpunit', 'cannot be read');

        yield 'no check' => [[], CheckOutcome::Passed, 10];
        yield 'a warning does not fail' => [[$passed, $warning], CheckOutcome::Passed, 10];
        yield 'one failure' => [[$passed, $failed, $warning], CheckOutcome::Failed, 11];
        yield 'incomplete wins over failed' => [[$incomplete, $failed], CheckOutcome::Incomplete, 12];
    }

    #[Test]
    public function writesTheDocumentOfTheCommand(): void
    {
        $results = [SpecificationResult::passed('phpstan', 'level max'), SpecificationResult::failed('psalm', 'no level'), SpecificationResult::failed('phpunit', 'no flag')];
        $expected = [
            'schema_version' => '1.0',
            'command' => 'spec:check',
            'specification' => ['repository' => 'KaririCode-PHP/specification', 'revision' => str_repeat('ab', 20), 'version' => '4.4.0', 'status' => 'release-candidate', 'arfa' => '1.3'],
            'status' => 'failed',
            'exit_code' => 11,
            'checks' => [
                ['check' => 'phpstan', 'status' => 'passed', 'message' => 'level max'],
                ['check' => 'psalm', 'status' => 'failed', 'message' => 'no level'],
                ['check' => 'phpunit', 'status' => 'failed', 'message' => 'no flag'],
            ],
        ];

        $this->assertSame($expected, SpecificationReportRecord::fields(new SpecificationReport($this->specification, null, $results)));

        $bound = SpecificationReportRecord::fields(new SpecificationReport($this->specification, ComponentRepository::tryFrom('KaririCode-PHP/demo'), $results));
        $this->assertSame(['schema_version', 'command', 'specification', 'expected_repository', 'status', 'exit_code', 'checks'], array_keys($bound));
        $this->assertSame('KaririCode-PHP/demo', $bound['expected_repository']);
    }

    #[Test]
    public function countsTheChecksByTheirStatus(): void
    {
        $report = new SpecificationReport($this->specification, null, [
            SpecificationResult::failed('psalm', 'no level'),
            SpecificationResult::warning('spec', 'not declared'),
            SpecificationResult::failed('phpunit', 'no flag'),
        ]);

        $this->assertSame([0, 1, 2, 0], array_map($report->count(...), SpecificationStatus::cases()));
    }
}
