<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Performance;

use InvalidArgumentException;

use const JSON_THROW_ON_ERROR;

use JsonException;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Core\DocumentationJsonFields;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Core\SpecificationPerformance;
use KaririCode\Devkit\Exception\MissingMeasuredRuntimeRecordException;
use KaririCode\Devkit\Exception\PerformanceMeasurementException;
use KaririCode\Devkit\Performance\InstructionCounter;
use KaririCode\Devkit\Performance\InstructionRun;
use KaririCode\Devkit\Performance\RunMode;
use KaririCode\Devkit\Performance\RuntimeRecord;
use KaririCode\Devkit\Performance\SteadyPass;
use KaririCode\Devkit\Performance\Workload;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RunMode::class)]
#[CoversClass(RuntimeRecord::class)]
#[CoversClass(MissingMeasuredRuntimeRecordException::class)]
#[CoversClass(PerformanceMeasurementException::class)]
#[CoversClass(SteadyPass::class)]
#[CoversClass(InstructionRun::class)]
#[CoversClass(Workload::class)]
#[CoversClass(InstructionCounter::class)]
#[UsesClass(Specification::class)]
#[UsesClass(SpecificationPerformance::class)]
#[UsesClass(DocumentationJsonFields::class)]
#[UsesClass(ProcessExecutor::class)]
final class MeasurementTest extends TestCase
{
    #[Test]
    public function eachModeSelectsItsEngine(): void
    {
        $this->assertSame(['-d', 'opcache.enable_cli=0'], RunMode::Plain->flags());
        $this->assertContains('opcache.jit=disable', RunMode::Opcache->flags());
        $this->assertContains('opcache.jit=tracing', RunMode::Jit->flags());
    }

    #[Test]
    public function withOpcacheNoFileIsLeftOutOfTheCacheForBeingNew(): void
    {
        $this->assertContains('opcache.file_update_protection=0', RunMode::Opcache->flags());
        $this->assertContains('opcache.file_update_protection=0', RunMode::Jit->flags());
        $this->assertNotContains('opcache.file_update_protection=0', RunMode::Plain->flags());
    }

    #[Test]
    #[DataProvider('records')]
    public function aRunProvesItsMode(RunMode $mode, RuntimeRecord $record, ?string $refusal): void
    {
        $actual = $mode->refusal($record);

        null === $refusal ? $this->assertNull($actual) : $this->assertStringContainsString($refusal, (string) $actual);
    }

    /** @return iterable<string, array{RunMode, RuntimeRecord, string|null}> */
    public static function records(): iterable
    {
        $record = static fn(bool $opcache, bool $jit, bool $instrumented = false): RuntimeRecord => new RuntimeRecord('8.4.21', $opcache, $jit, 0, $instrumented);

        yield 'plain' => [RunMode::Plain, $record(false, false), null];
        yield 'plain with OPcache' => [RunMode::Plain, $record(true, false), 'OPcache was on'];
        yield 'plain with impossible JIT' => [RunMode::Plain, $record(false, true), 'reported on without OPcache'];
        yield 'opcache' => [RunMode::Opcache, $record(true, false), null];
        yield 'opcache missing' => [RunMode::Opcache, $record(false, false), 'is the opcache extension loaded?'];
        yield 'opcache with the JIT' => [RunMode::Opcache, $record(true, true), 'is the opcache extension loaded?'];
        yield 'jit' => [RunMode::Jit, $record(true, true), null];
        yield 'jit off, as PCOV leaves it' => [RunMode::Jit, $record(true, false), 'The JIT was off'];
        yield 'JIT without OPcache' => [RunMode::Jit, $record(false, true), 'reported on without OPcache'];
        yield 'instrumented' => [RunMode::Jit, $record(true, true, true), 'Xdebug or PCOV instrumented the run'];
    }

    #[Test]
    public function theProbeReportsTheProcessItRanIn(): void
    {
        $probe = (string) tempnam(sys_get_temp_dir(), 'kcode-probe-test-');
        $script = (string) tempnam(sys_get_temp_dir(), 'kcode-probe-script-');
        file_put_contents($probe, RuntimeRecord::PROBE);
        // A cycle the collector frees: one run.
        file_put_contents($script, '<?php $node = new stdClass(); $node->self = $node; unset($node); gc_collect_cycles();');

        try {
            $exit = new ProcessExecutor(sys_get_temp_dir())->execute('php', [PHP_BINARY, '-d', 'pcov.enabled=0', '-d', 'xdebug.mode=off', '-d', 'opcache.enable_cli=0', '-d', 'auto_prepend_file=' . $probe, $script], false, 60)->exitCode;
            $record = RuntimeRecord::fromJson((string) file_get_contents($probe . '.json'));
        } finally {
            @unlink($probe . '.json');
            unlink($probe);
            unlink($script);
        }

        $this->assertSame(0, $exit);
        $this->assertSame(PHP_VERSION, $record->phpVersion);
        $this->assertFalse($record->opcache);
        $this->assertFalse($record->jit);
        $this->assertFalse($record->instrumented);
        $this->assertSame(1, $record->gcRuns);
    }

    #[Test]
    public function aRecordWithoutAVersionIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RuntimeRecord::fromJson('{"opcache": true}');
    }

    #[Test]
    public function anUnreadableRecordIsRefused(): void
    {
        try {
            RuntimeRecord::fromJson('{');
            $this->fail('The malformed runtime record was accepted.');
        } catch (MissingMeasuredRuntimeRecordException $exception) {
            $this->assertInstanceOf(Runtime::class, $exception);
            $this->assertSame(9723, $exception->getCode());
            $this->assertSame('The measured process left no runtime record.', $exception->getMessage());
            $this->assertInstanceOf(JsonException::class, $exception->getPrevious());
        }
    }

    #[Test]
    #[DataProvider('invalidRuntimeRecords')]
    public function incompleteOrMistypedRuntimeRecordsAreRefused(string $json): void
    {
        $this->expectException(MissingMeasuredRuntimeRecordException::class);
        RuntimeRecord::fromJson($json);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidRuntimeRecords(): iterable
    {
        yield 'no observations' => ['{"php_version":"8.5.0"}'];
        yield 'empty version' => ['{"php_version":" ","opcache":false,"jit":false,"gc_runs":0,"instrumented":false}'];
        yield 'wrong version type' => ['{"php_version":8,"opcache":false,"jit":false,"gc_runs":0,"instrumented":false}'];
        yield 'missing OPcache' => ['{"php_version":"8.5.0","jit":false,"gc_runs":0,"instrumented":false}'];
        yield 'wrong OPcache type' => ['{"php_version":"8.5.0","opcache":0,"jit":false,"gc_runs":0,"instrumented":false}'];
        yield 'missing JIT' => ['{"php_version":"8.5.0","opcache":false,"gc_runs":0,"instrumented":false}'];
        yield 'wrong JIT type' => ['{"php_version":"8.5.0","opcache":false,"jit":"false","gc_runs":0,"instrumented":false}'];
        yield 'negative GC' => ['{"php_version":"8.5.0","opcache":false,"jit":false,"gc_runs":-1,"instrumented":false}'];
        yield 'fractional GC' => ['{"php_version":"8.5.0","opcache":false,"jit":false,"gc_runs":0.5,"instrumented":false}'];
        yield 'unknown instrumentation' => ['{"php_version":"8.5.0","opcache":false,"jit":false,"gc_runs":0,"instrumented":null}'];
    }

    #[Test]
    public function theCounterRunsCachegrindAsTheSpecificationStates(): void
    {
        $manifest = json_decode(Specification::bundled()->manifest, true, 64, JSON_THROW_ON_ERROR);
        $this->assertIsArray($manifest);
        $counter = explode(' ', (string) $manifest['rules']['performance']['instructionGate']['counter']);

        $command = new InstructionCounter(new ProcessExecutor(sys_get_temp_dir()), '/run/probe.php')->command(new Workload('/bench/work.php', ['a'], 1), RunMode::Jit, 3);
        $valgrind = array_search('valgrind', $command, true);

        $this->assertIsInt($valgrind);
        $this->assertSame($counter, \array_slice($command, $valgrind + 1, \count($counter)));
        $this->assertSame(['/bench/work.php', '3', 'a'], \array_slice($command, -3));
    }

    #[Test]
    public function aSteadyPassIsTheDifferenceOfTwoRuns(): void
    {
        $shorter = new InstructionRun(1_000, new RuntimeRecord('8.4.21', true, true, 1, false));
        $longer = new InstructionRun(1_600, new RuntimeRecord('8.4.21', true, true, 3, false));

        $pass = new SteadyPass(RunMode::Jit, $shorter, $longer);

        $this->assertSame(600, $pass->instructions);
        $this->assertSame(['mode' => 'jit', 'instructions' => 600, 'runs' => [1_000, 1_600], 'gc_runs' => [1, 3], 'php_version' => '8.4.21'], $pass->toArray());
    }

    #[Test]
    public function aPassThatCostNothingIsRefused(): void
    {
        $run = new InstructionRun(1_000, new RuntimeRecord('8.4.21', false, false, 0, false));

        $this->expectException(PerformanceMeasurementException::class);
        $this->expectExceptionCode(9728);
        $this->expectExceptionMessage('A pass cost nothing: 1000 then 1000 instructions.');
        new SteadyPass(RunMode::Plain, $run, $run);
    }

    #[Test]
    #[DataProvider('incompatiblePasses')]
    public function aPassWithAnIncompatibleRuntimeIsRefused(RuntimeRecord $shorter, RuntimeRecord $longer): void
    {
        $this->expectException(PerformanceMeasurementException::class);
        $this->expectExceptionCode(9728);
        new SteadyPass(RunMode::Plain, new InstructionRun(100, $shorter), new InstructionRun(200, $longer));
    }

    /** @return iterable<string, array{RuntimeRecord, RuntimeRecord}> */
    public static function incompatiblePasses(): iterable
    {
        $valid = new RuntimeRecord('8.4.29', false, false, 0, false);
        $wrongMode = new RuntimeRecord('8.4.29', true, false, 0, false);
        yield 'version' => [$valid, new RuntimeRecord('8.5.14', false, false, 0, false)];
        yield 'shorter mode' => [$wrongMode, $valid];
        yield 'longer mode' => [$valid, $wrongMode];
    }

    #[Test]
    public function aWorkloadNeedsAnAbsoluteScriptAndABoundedWarmup(): void
    {
        $workload = new Workload('/bench/work.php', ['a'], 0);

        $this->assertSame(['a'], $workload->arguments);
        $this->assertSame(0, $workload->warmup);

        foreach ([['bench/work.php', 1], ['/bench/work.php', -1], ['/bench/work.php', 101]] as [$script, $warmup]) {
            try {
                new Workload($script, [], $warmup);
                $this->fail('Accepted ' . $script . ' with ' . $warmup . ' warm-up passes.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
