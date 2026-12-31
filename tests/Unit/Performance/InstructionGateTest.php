<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Performance;

use InvalidArgumentException;
use KaririCode\Devkit\Core\CheckOutcome;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidInstructionBaselineException;
use KaririCode\Devkit\Performance\BaselineLane;
use KaririCode\Devkit\Performance\Benchmark;
use KaririCode\Devkit\Performance\BenchmarkPlan;
use KaririCode\Devkit\Performance\InstructionBaseline;
use KaririCode\Devkit\Performance\InstructionBaselineReader;
use KaririCode\Devkit\Performance\InstructionBaselineRecord;
use KaririCode\Devkit\Performance\InstructionGate;
use KaririCode\Devkit\Performance\InstructionOutcome;
use KaririCode\Devkit\Performance\InstructionRun;
use KaririCode\Devkit\Performance\LaneComparison;
use KaririCode\Devkit\Performance\LaneVerdict;
use KaririCode\Devkit\Performance\PerformanceEvidence;
use KaririCode\Devkit\Performance\PerformanceEvidenceRecord;
use KaririCode\Devkit\Performance\RunMode;
use KaririCode\Devkit\Performance\RuntimeRecord;
use KaririCode\Devkit\Performance\SteadyPass;
use KaririCode\Devkit\Performance\Workload;
use KaririCode\Devkit\ValueObject\GitRevision;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(InstructionGate::class)]
#[CoversClass(InstructionOutcome::class)]
#[CoversClass(LaneComparison::class)]
#[CoversClass(InstructionBaseline::class)]
#[CoversClass(InstructionBaselineReader::class)]
#[CoversClass(InstructionBaselineRecord::class)]
#[CoversClass(BaselineLane::class)]
#[CoversClass(PerformanceEvidenceRecord::class)]
#[CoversClass(Benchmark::class)]
#[CoversClass(InvalidInstructionBaselineException::class)]
final class InstructionGateTest extends TestCase
{
    #[Test]
    #[DataProvider('verdicts')]
    public function comparesEachLaneWithTheBaseline(int $measured, int $recorded, LaneVerdict $verdict, CheckOutcome $status): void
    {
        $outcome = $this->gate()->evaluate(['work/jit' => $this->pass($measured)], new InstructionBaseline('8.4.21', ['work/jit' => new BaselineLane($recorded)]), '8.4.21');

        $this->assertSame($status, $outcome->status());
        $this->assertSame($verdict, $outcome->lanes[0]->verdict);
        $this->assertSame('work', $outcome->lanes[0]->benchmark);
        $this->assertSame(RunMode::Jit, $outcome->lanes[0]->pass->mode);
    }

    /** @return iterable<string, array{int, int, LaneVerdict, CheckOutcome}> */
    public static function verdicts(): iterable
    {
        yield 'equal' => [1_000, 1_000, LaneVerdict::Passed, CheckOutcome::Passed];
        yield 'within the tolerance' => [1_010, 1_000, LaneVerdict::Passed, CheckOutcome::Passed];
        yield 'above the tolerance' => [1_011, 1_000, LaneVerdict::Regressed, CheckOutcome::Failed];
        yield 'below the tolerance' => [989, 1_000, LaneVerdict::Improved, CheckOutcome::Passed];
    }

    #[Test]
    public function theEvidenceRetainsBothCollectionCountsOfEachLane(): void
    {
        $shorter = new InstructionRun(1_000, new RuntimeRecord('8.4.21', true, true, 1, false));
        $longer = new InstructionRun(1_600, new RuntimeRecord('8.4.21', true, true, 3, false));
        $measured = ['work/jit' => new SteadyPass(RunMode::Jit, $shorter, $longer), 'double/jit' => $this->pass(1_500)];
        $baseline = new InstructionBaseline('8.4.20', ['work/jit' => new BaselineLane(600), 'double/jit' => new BaselineLane(1_200, 2.0)]);

        $document = PerformanceEvidenceRecord::fields(new PerformanceEvidence(GitRevision::from(str_repeat('b', 40)), $this->gate()->evaluate($measured, $baseline, '8.4.21')));

        $seal = $document['evidence_sha256'];
        unset($document['evidence_sha256']);
        $this->assertSame([
            'schema_version' => '1.0',
            'command' => 'perf:cachegrind',
            'revision' => str_repeat('b', 40),
            'php_version' => PHP_VERSION,
            'status' => 'incomplete',
            'exit_code' => 2,
            'findings_count' => 0,
            'findings' => [],
            'metrics' => [
                'measured_php_version' => '8.4.21',
                'baseline_php_version' => '8.4.20',
                'tolerance' => 0.01,
                'lanes' => [
                    ['benchmark' => 'work', 'mode' => 'jit', 'instructions' => 600, 'gc_runs' => [1, 3], 'ratio' => null, 'baseline' => 600, 'change' => null, 'verdict' => 'undecided'],
                    ['benchmark' => 'double', 'mode' => 'jit', 'instructions' => 1_500, 'gc_runs' => [0, 0], 'ratio' => 2.5, 'baseline' => 2.0, 'change' => 0.25, 'verdict' => 'regressed'],
                ],
            ],
        ], $document);
        $this->assertSame(hash('sha256', json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)), $seal);
    }

    #[Test]
    public function aReferenceTurnsTheValueIntoARatioThatSurvivesANewPhp(): void
    {
        $gate = $this->gate();
        $measured = ['work/jit' => $this->pass(1_000), 'double/jit' => $this->pass(2_500)];

        $baseline = $gate->baseline($measured, '8.4.21');
        $this->assertEquals(new BaselineLane(2_500, 2.5), $baseline->lanes['double/jit']);
        $this->assertNull($baseline->lanes['work/jit']->ratio);

        $outcome = $gate->evaluate($measured, $baseline, '8.5.0');
        $this->assertSame(CheckOutcome::Incomplete, $outcome->status());
        $this->assertSame([LaneVerdict::Undecided, LaneVerdict::Passed], $this->verdictsOf($outcome));
        $this->assertSame(2.5, $outcome->lanes[1]->ratio);
        $this->assertSame(0.0, $outcome->lanes[1]->change);
    }

    #[Test]
    public function incompleteWinsOverFailed(): void
    {
        $measured = ['work/jit' => $this->pass(2_000), 'double/jit' => $this->pass(2_000)];

        $outcome = $this->gate()->evaluate($measured, new InstructionBaseline('8.4.21', ['work/jit' => new BaselineLane(1_000)]), '8.4.21');

        $this->assertSame(CheckOutcome::Incomplete, $outcome->status());
        $this->assertSame([LaneVerdict::Regressed, LaneVerdict::Undecided], $this->verdictsOf($outcome));
        $this->assertNull($outcome->lanes[1]->baseline);
        $this->assertTrue($outcome->contains(LaneVerdict::Undecided));
        $this->assertFalse($outcome->contains(LaneVerdict::Improved));
    }

    #[Test]
    public function theBaselineRoundTripsThroughItsRecord(): void
    {
        $baseline = new InstructionBaseline('8.4.21', ['z/jit' => new BaselineLane(7, 1.0), 'a/plain' => new BaselineLane(5)]);

        $fields = InstructionBaselineRecord::fields($baseline);
        $read = InstructionBaselineReader::read($fields);

        $this->assertSame([
            'schema_version' => '1.0',
            'php_version' => '8.4.21',
            'lanes' => ['a/plain' => ['instructions' => 5, 'ratio' => null], 'z/jit' => ['instructions' => 7, 'ratio' => 1.0]],
        ], $fields);
        $this->assertSame('8.4.21', $read->phpVersion);
        $this->assertSame(['a/plain', 'z/jit'], array_keys($read->lanes));
        $this->assertEquals(['a/plain' => new BaselineLane(5), 'z/jit' => new BaselineLane(7, 1.0)], $read->lanes);
    }

    #[Test]
    #[DataProvider('invalidBaselines')]
    public function refusesAnInvalidBaseline(string $json, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        InstructionBaselineReader::read(Decoded::map(json_decode($json, true, 8)) ?? []);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidBaselines(): iterable
    {
        yield 'not JSON' => ['{', 'not a schema 1.0 document'];
        yield 'other schema' => ['{"schema_version": "2.0", "php_version": "8.4.21", "lanes": {}}', 'not a schema 1.0 document'];
        yield 'no PHP version' => ['{"schema_version": "1.0", "lanes": {}}', 'not a schema 1.0 document'];
        yield 'count of zero' => ['{"schema_version": "1.0", "php_version": "8.4.21", "lanes": {"a/jit": {"instructions": 0}}}', 'invalid lane a/jit'];
        yield 'integer ratio' => ['{"schema_version": "1.0", "php_version": "8.4.21", "lanes": {"a/jit": {"instructions": 5, "ratio": 2}}}', 'invalid lane a/jit'];
        yield 'ratio of zero' => ['{"schema_version": "1.0", "php_version": "8.4.21", "lanes": {"a/jit": {"instructions": 5, "ratio": 0.0}}}', 'invalid lane a/jit'];
        yield 'count as text' => ['{"schema_version": "1.0", "php_version": "8.4.21", "lanes": {"a/jit": {"instructions": "5"}}}', 'invalid lane a/jit'];
        yield 'lane that is no object' => ['{"schema_version": "1.0", "php_version": "8.4.21", "lanes": {"a/jit": 5}}', 'invalid lane a/jit'];
    }

    /** @return list<LaneVerdict> */
    private function verdictsOf(InstructionOutcome $outcome): array
    {
        return array_map(static fn(LaneComparison $lane): LaneVerdict => $lane->verdict, $outcome->lanes);
    }

    private function gate(): InstructionGate
    {
        $work = new Workload('/bench/work.php', [], 1);

        return new InstructionGate(new BenchmarkPlan(['work' => new Benchmark('work', $work), 'double' => new Benchmark('double', $work, 'work')], [RunMode::Jit], 0.01));
    }

    private function pass(int $instructions): SteadyPass
    {
        $record = new RuntimeRecord('8.4.21', true, true, 0, false);

        return new SteadyPass(RunMode::Jit, new InstructionRun(10_000, $record), new InstructionRun(10_000 + $instructions, $record));
    }
}
