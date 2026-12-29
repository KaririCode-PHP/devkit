<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Performance;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Devkit\Core\DocumentationJsonFields;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Core\SpecificationPerformance;
use KaririCode\Devkit\Exception\InvalidBenchmarkDefinitionException;
use KaririCode\Devkit\Exception\InvalidBenchmarkPlanException;
use KaririCode\Devkit\Performance\Benchmark;
use KaririCode\Devkit\Performance\BenchmarkPlan;
use KaririCode\Devkit\Performance\PerformancePolicy;
use KaririCode\Devkit\Performance\PerformanceSettings;
use KaririCode\Devkit\Performance\RunMode;
use KaririCode\Devkit\Performance\Workload;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BenchmarkPlan::class)]
#[CoversClass(Benchmark::class)]
#[CoversClass(PerformancePolicy::class)]
#[CoversClass(PerformanceSettings::class)]
#[CoversClass(Workload::class)]
#[CoversClass(InvalidBenchmarkDefinitionException::class)]
#[CoversClass(InvalidBenchmarkPlanException::class)]
#[UsesClass(Specification::class)]
#[UsesClass(SpecificationPerformance::class)]
#[UsesClass(DocumentationJsonFields::class)]
final class BenchmarkPlanTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        $this->root = realpath(sys_get_temp_dir()) . '/kcode-plan-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/bench', 0o700, true);
        touch($this->root . '/bench/work.php');
    }

    protected function tearDown(): void
    {
        unlink($this->root . '/bench/work.php');
        rmdir($this->root . '/bench');
        rmdir($this->root);
    }

    #[Test]
    public function whatAComponentLeavesOutComesFromTheSpecification(): void
    {
        $plan = BenchmarkPlan::fromArray(['benchmarks' => [
            'work' => ['script' => 'bench/work.php'],
            'other' => ['script' => 'bench/work.php', 'arguments' => ['x'], 'warmup' => 3, 'reference' => 'work'],
        ]], $this->root, $this->standard());

        $this->assertSame([RunMode::Plain], $plan->modes);
        $this->assertSame(0.02, $plan->tolerance);
        $this->assertSame('performance-baseline.json', $plan->baseline);
        $this->assertSame($this->root . '/bench/work.php', $plan->benchmarks['work']->workload->script);
        $this->assertSame(2, $plan->benchmarks['work']->workload->warmup);
        $this->assertSame(['x'], $plan->benchmarks['other']->workload->arguments);
        $this->assertSame(3, $plan->benchmarks['other']->workload->warmup);
        $this->assertSame('work', $plan->benchmarks['other']->reference);
    }

    #[Test]
    public function theBundledSpecificationMeasuresWithOpcacheAndJitWithinOnePercent(): void
    {
        $plan = BenchmarkPlan::fromArray(['benchmarks' => ['work' => ['script' => 'bench/work.php']]], $this->root, Specification::bundled()->performance);

        $this->assertSame([RunMode::Opcache, RunMode::Jit], $plan->modes);
        $this->assertSame(0.01, $plan->tolerance);
        $this->assertSame(1, $plan->benchmarks['work']->workload->warmup);
    }

    #[Test]
    public function readsTheModesToleranceAndBaseline(): void
    {
        $plan = BenchmarkPlan::fromArray(['modes' => ['plain', 'jit', 'plain'], 'tolerance' => 0.3, 'instruction_baseline' => 'perf/instructions.json'], $this->root, $this->standard());

        $this->assertSame([], $plan->benchmarks);
        $this->assertSame([RunMode::Plain, RunMode::Jit], $plan->modes);
        $this->assertSame(0.3, $plan->tolerance);
        $this->assertSame('perf/instructions.json', $plan->baseline);
        $this->assertSame([RunMode::Jit], $plan->withModes('jit')->modes);
    }

    #[Test]
    public function aModeOutsideThePlanIsRefused(): void
    {
        $this->expectExceptionMessage('--mode: jit is not one of performance.modes.');
        BenchmarkPlan::fromArray([], $this->root, $this->standard())->withModes('plain,jit');
    }

    #[Test]
    public function aToleranceAboveTheCeilingOfTheSpecificationIsRefused(): void
    {
        $this->expectExceptionMessage('performance.tolerance: expected a fraction above 0 and at most 0.3.');
        BenchmarkPlan::fromArray(['tolerance' => 0.31], $this->root, $this->standard());
    }

    #[Test]
    public function invalidDefinitionPreservesTypedContextAndDoesNotEchoControlCharacters(): void
    {
        $name = "invalid\nname";

        try {
            BenchmarkPlan::fromArray(settings: ['benchmarks' => [$name => []]], root: $this->root, standard: $this->standard());
            $this->fail('The malformed benchmark was admitted.');
        } catch (InvalidBenchmarkPlanException $exception) {
            $this->assertInstanceOf(Configuration::class, $exception);
            $this->assertSame(9700, $exception->getCode());
            $this->assertSame($name, $exception->context);
            $this->assertStringNotContainsString("\n", $exception->getMessage());
            $this->assertInstanceOf(InvalidBenchmarkDefinitionException::class, $exception->getPrevious());
        }
    }

    /** @param array<string, mixed> $settings */
    #[Test]
    #[DataProvider('invalidSettings')]
    public function refusesAnInvalidSetting(array $settings, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        BenchmarkPlan::fromArray($settings, $this->root, $this->standard());
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidSettings(): iterable
    {
        yield 'unknown key' => [['bench' => []], 'performance: unknown setting bench'];
        yield 'benchmarks as a list' => [['benchmarks' => [['script' => 'bench/work.php']]], 'expected benchmarks by name'];
        yield 'upper-case name' => [['benchmarks' => ['Work' => ['script' => 'bench/work.php']]], 'performance.benchmarks.Work'];
        yield 'missing script' => [['benchmarks' => ['work' => ['script' => 'bench/none.php']]], 'performance.benchmarks.work'];
        yield 'no script' => [['benchmarks' => ['work' => []]], 'performance.benchmarks.work'];
        yield 'directory' => [['benchmarks' => ['work' => ['script' => 'bench']]], 'performance.benchmarks.work'];
        yield 'arguments not strings' => [['benchmarks' => ['work' => ['script' => 'bench/work.php', 'arguments' => [1]]]], 'performance.benchmarks.work'];
        yield 'too many warm-up passes' => [['benchmarks' => ['work' => ['script' => 'bench/work.php', 'warmup' => 101]]], 'performance.benchmarks.work'];
        yield 'reference not a string' => [['benchmarks' => ['work' => ['script' => 'bench/work.php', 'reference' => 1]]], 'performance.benchmarks.work'];
        yield 'unknown reference' => [['benchmarks' => ['work' => ['script' => 'bench/work.php', 'reference' => 'none']]], 'the reference must be another benchmark'];
        yield 'chained reference' => [['benchmarks' => [
            'a' => ['script' => 'bench/work.php'],
            'b' => ['script' => 'bench/work.php', 'reference' => 'a'],
            'c' => ['script' => 'bench/work.php', 'reference' => 'b'],
        ]], 'performance.benchmarks.c: the reference'];
        yield 'unknown mode' => [['modes' => ['tracing']], 'performance.modes: tracing is not plain, opcache or jit.'];
        yield 'no mode' => [['modes' => []], 'expected a non-empty list'];
        yield 'zero tolerance' => [['tolerance' => 0], 'performance.tolerance'];
        yield 'tolerance as text' => [['tolerance' => '1%'], 'performance.tolerance'];
        yield 'empty baseline path' => [['instruction_baseline' => ''], 'performance.instruction_baseline: expected a file path.'];
        yield 'baseline path not a string' => [['instruction_baseline' => 1], 'performance.instruction_baseline: expected a file path.'];
    }

    /** A specification whose defaults differ from those of 4.6.0, so a value copied into kcode shows. */
    private function standard(): SpecificationPerformance
    {
        return new SpecificationPerformance(
            ['KC-PERF-001'],
            1.8,
            1.2,
            ['plain', 'opcache', 'jit'],
            ['plain', 'opcache', 'jit'],
            ['plain'],
            0.02,
            0.3,
            2,
            'perf:audit',
            'performance.audit_baseline',
            'perf:cachegrind',
            'performance.benchmarks',
        );
    }
}
