<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Performance;

use InvalidArgumentException;
use KaririCode\Devkit\Performance\Benchmark;
use KaririCode\Devkit\Performance\BenchmarkPlan;
use KaririCode\Devkit\Performance\InstructionBaseline;
use KaririCode\Devkit\Performance\InstructionGate;
use KaririCode\Devkit\Performance\InstructionRun;
use KaririCode\Devkit\Performance\RunMode;
use KaririCode\Devkit\Performance\RuntimeRecord;
use KaririCode\Devkit\Performance\SteadyPass;
use KaririCode\Devkit\Performance\Workload;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(InstructionGate::class)]
#[CoversClass(InstructionBaseline::class)]
#[CoversClass(Benchmark::class)]
final class InstructionGateTest extends TestCase
{
    #[Test]
    #[DataProvider('verdicts')]
    public function comparesEachLaneWithTheBaseline(int $measured, int $recorded, string $verdict, string $status): void
    {
        $outcome = $this->gate()->evaluate(['work/jit' => $this->pass($measured)], new InstructionBaseline('8.4.21', ['work/jit' => ['instructions' => $recorded, 'ratio' => null]]), '8.4.21');

        $this->assertSame($status, $outcome['status']);
        $this->assertSame($verdict, $outcome['lanes'][0]['verdict']);
        $this->assertSame('work', $outcome['lanes'][0]['benchmark']);
        $this->assertSame('jit', $outcome['lanes'][0]['mode']);
    }

    /** @return iterable<string, array{int, int, string, string}> */
    public static function verdicts(): iterable
    {
        yield 'equal' => [1_000, 1_000, 'passed', 'passed'];
        yield 'within the tolerance' => [1_010, 1_000, 'passed', 'passed'];
        yield 'above the tolerance' => [1_011, 1_000, 'regressed', 'failed'];
        yield 'below the tolerance' => [989, 1_000, 'improved', 'passed'];
    }

    #[Test]
    public function retainsBothCollectionCountsInItsLaneVerdict(): void
    {
        $shorter = new InstructionRun(1_000, new RuntimeRecord('8.4.21', true, true, 1, false));
        $longer = new InstructionRun(1_600, new RuntimeRecord('8.4.21', true, true, 3, false));
        $pass = new SteadyPass(RunMode::Jit, $shorter, $longer);
        $baseline = new InstructionBaseline('8.4.21', ['work/jit' => ['instructions' => 600, 'ratio' => null]]);

        $outcome = $this->gate()->evaluate(['work/jit' => $pass], $baseline, '8.4.21');

        $this->assertSame([1, 3], $outcome['lanes'][0]['gc_runs']);
        $this->assertSame(600, $outcome['lanes'][0]['instructions']);
        $this->assertSame('passed', $outcome['status']);
    }

    #[Test]
    public function aReferenceTurnsTheValueIntoARatioThatSurvivesANewPhp(): void
    {
        $gate = $this->gate();
        $measured = ['work/jit' => $this->pass(1_000), 'double/jit' => $this->pass(2_500)];

        $baseline = $gate->baseline($measured, '8.4.21');
        $this->assertSame(['instructions' => 2_500, 'ratio' => 2.5], $baseline->lanes['double/jit']);
        $this->assertNull($baseline->lanes['work/jit']['ratio']);

        $outcome = $gate->evaluate($measured, $baseline, '8.5.0');
        $this->assertSame('incomplete', $outcome['status']);
        $this->assertSame(['undecided', 'passed'], array_column($outcome['lanes'], 'verdict'));
        $this->assertSame(2.5, $outcome['lanes'][1]['ratio']);
        $this->assertSame(0.0, $outcome['lanes'][1]['change']);
    }

    #[Test]
    public function incompleteWinsOverFailed(): void
    {
        $measured = ['work/jit' => $this->pass(2_000), 'double/jit' => $this->pass(2_000)];

        $outcome = $this->gate()->evaluate($measured, new InstructionBaseline('8.4.21', ['work/jit' => ['instructions' => 1_000, 'ratio' => null]]), '8.4.21');

        $this->assertSame('incomplete', $outcome['status']);
        $this->assertSame(['regressed', 'undecided'], array_column($outcome['lanes'], 'verdict'));
    }

    #[Test]
    public function theBaselineRoundTripsThroughJson(): void
    {
        $baseline = new InstructionBaseline('8.4.21', ['z/jit' => ['instructions' => 7, 'ratio' => 1.0], 'a/plain' => ['instructions' => 5, 'ratio' => null]]);

        $json = $baseline->toJson();
        $read = InstructionBaseline::fromJson($json);

        $this->assertStringContainsString('"ratio": 1.0', $json);
        $this->assertLessThan(strpos($json, 'z/jit'), strpos($json, 'a/plain'));
        $this->assertSame('8.4.21', $read->phpVersion);
        $this->assertSame(['a/plain' => ['instructions' => 5, 'ratio' => null], 'z/jit' => ['instructions' => 7, 'ratio' => 1.0]], $read->lanes);
    }

    #[Test]
    #[DataProvider('invalidBaselines')]
    public function refusesAnInvalidBaseline(string $json, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        InstructionBaseline::fromJson($json);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidBaselines(): iterable
    {
        yield 'not JSON' => ['{', 'not a schema 1.0 document'];
        yield 'other schema' => ['{"schema_version": "2.0", "php_version": "8.4.21", "lanes": {}}', 'not a schema 1.0 document'];
        yield 'no PHP version' => ['{"schema_version": "1.0", "lanes": {}}', 'not a schema 1.0 document'];
        yield 'count of zero' => ['{"schema_version": "1.0", "php_version": "8.4.21", "lanes": {"a/jit": {"instructions": 0}}}', 'invalid lane a/jit'];
        yield 'integer ratio' => ['{"schema_version": "1.0", "php_version": "8.4.21", "lanes": {"a/jit": {"instructions": 5, "ratio": 2}}}', 'invalid lane a/jit'];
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
