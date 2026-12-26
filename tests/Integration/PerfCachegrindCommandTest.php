<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\AbstractPerformanceCommand;
use KaririCode\Devkit\Command\PerfCachegrindCommand;
use KaririCode\Devkit\Performance\BenchmarkPlan;
use KaririCode\Devkit\Performance\InstructionBaseline;
use KaririCode\Devkit\Performance\InstructionCounter;
use KaririCode\Devkit\Performance\InstructionGate;
use KaririCode\Devkit\Performance\RunMode;
use KaririCode\Devkit\Performance\RuntimeRecord;
use KaririCode\Devkit\Performance\SteadyPass;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Runs `kcode perf:cachegrind` with a stand-in valgrind that runs the command it is given and reports as
 * its instruction count what the workload prints: the workloads print a count that grows by a fixed step
 * per pass, so each steady pass is known in advance. The real Valgrind measures in tests/performance-proof.php.
 */
#[CoversClass(PerfCachegrindCommand::class)]
#[CoversClass(AbstractPerformanceCommand::class)]
#[CoversClass(BenchmarkPlan::class)]
#[CoversClass(InstructionBaseline::class)]
#[CoversClass(InstructionCounter::class)]
#[CoversClass(InstructionGate::class)]
#[CoversClass(RunMode::class)]
#[CoversClass(RuntimeRecord::class)]
#[CoversClass(SteadyPass::class)]
final class PerfCachegrindCommandTest extends KcodeTestCase
{
    private string $fakes = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakes = \dirname($this->projectRoot) . '/fakes';
        mkdir($this->fakes);
        file_put_contents($this->fakes . '/valgrind', <<<'SH'
            #!/bin/sh
            [ "$1" = "--version" ] && { echo valgrind-3.22.0; exit 0; }
            shift 3
            count=$("$@") || exit $?
            printf '==1== Cachegrind, a high-precision tracing profiler\n==1== I   refs:      %s\n' "$count" >&2
            SH);
        chmod($this->fakes . '/valgrind', 0o755);
        symlink(PHP_BINARY, $this->fakes . '/php');
        mkdir($this->projectRoot . '/bench');
        // A start-up of 1,000,000 instructions and a fixed cost per pass, printed with thousands separators.
        file_put_contents($this->projectRoot . '/bench/work.php', "<?php echo number_format(1_000_000 + (int) \$argv[2] * (int) \$argv[1]);\n");
        $this->configure("['work' => ['script' => 'bench/work.php', 'arguments' => ['250']], 'double' => ['script' => 'bench/work.php', 'arguments' => ['500'], 'reference' => 'work']]");
    }

    #[Test]
    public function reportsInvalidOrUnwritableBaselines(): void
    {
        self::assertStringContainsString('Count the instructions', $this->kcode(['--help', '--json'])['stdout']);
        $path = $this->projectRoot . '/instructions.json';
        file_put_contents($path, '{}');
        $bad = $this->gate([]);
        self::assertSame(2, $bad['exitCode']);
        self::assertStringContainsString('not a schema 1.0 document', $bad['stderr']);

        unlink($path);
        mkdir($path);
        $blocked = $this->gate(['--update-baseline']);
        self::assertSame(2, $blocked['exitCode']);
        self::assertStringContainsString('Cannot write the instruction baseline', $blocked['stderr']);
    }

    #[Test]
    public function refusesFailedProcessesMissingCountsAndInstrumentedMeasurements(): void
    {
        $tool = $this->fakes . '/valgrind';
        $header = "#!/bin/sh\n[ \"\$1\" = \"--version\" ] && exit 0\n";
        foreach (['echo broken >&2; exit 17' => 'exit 17', 'echo no-count >&2' => 'did not report a single valid instruction count'] as $body => $reason) {
            file_put_contents($tool, $header . $body);
            $result = $this->gate(['--update-baseline']);
            self::assertSame(2, $result['exitCode']);
            self::assertStringContainsString($reason, $result['stderr']);
        }
        file_put_contents($tool, $header . <<<'SH'
            for opt in "$@"; do
              case "$opt" in
                auto_prepend_file=*) echo '{"php_version":"8.4","opcache":false,"jit":false,"gc_runs":0,"instrumented":true}' > "${opt#*=}.json" ;;
              esac
            done
            printf '==1== Cachegrind, a high-precision tracing profiler\n==1== I refs: 12\n' >&2
            SH);
        $instrumented = $this->gate(['--update-baseline']);
        self::assertSame(2, $instrumented['exitCode']);
        self::assertStringContainsString('instrumented the run', $instrumented['stderr']);
        self::assertFileDoesNotExist($this->projectRoot . '/instructions.json');
    }

    #[Test]
    public function recordsTheBaselineAndPassesAgainstIt(): void
    {
        $recorded = $this->gate(['--update-baseline']);

        $this->assertSame(0, $recorded['exitCode'], $recorded['stderr']);
        $this->assertStringContainsString('Recorded 2 lane(s) measured on PHP ' . PHP_VERSION, $recorded['stdout']);
        $baseline = $this->baseline();
        $this->assertSame(PHP_VERSION, $baseline['php_version']);
        $this->assertSame(['instructions' => 250, 'ratio' => null], $baseline['lanes']['work/plain']);
        $this->assertSame(['instructions' => 500, 'ratio' => 2.0], $baseline['lanes']['double/plain']);

        $checked = $this->gate(['--json']);

        $this->assertSame(0, $checked['exitCode'], $checked['stderr']);
        $evidence = json_decode($checked['stdout'], true, 32, JSON_THROW_ON_ERROR);
        $this->assertIsArray($evidence);
        $this->assertSame('perf:cachegrind', $evidence['command']);
        $this->assertSame('passed', $evidence['status']);
        $this->assertSame(['passed', 'passed'], array_column($evidence['metrics']['lanes'], 'verdict'));
        $this->assertSame([0, 0], $evidence['metrics']['lanes'][0]['gc_runs']);
        $this->assertStringContainsString('perf:cachegrind: work/plain', $checked['stderr']);
    }

    #[Test]
    #[DataProvider('unreliableMeasurements')]
    public function refusesInconsistentMeasurementsWithoutWritingABaseline(string $fault, string $reason): void
    {
        file_put_contents($this->fakes . '/valgrind', <<<'SH'
            #!/bin/sh
            [ "$1" = "--version" ] && exit 0
            for opt; do
                case "$opt" in auto_prepend_file=*) probe="${opt#*=}";; esac
                last="$opt"
            done
            shift 3
            count=$("$@") || exit $?
            version=8.4.29
            case "$KCODE_TEST_MEASUREMENT_FAULT" in
                pair) [ "$count" = "1,000,750" ] && version=8.5.14;;
                campaign) [ "$last" = "500" ] && version=8.5.14;;
            esac
            case "$KCODE_TEST_MEASUREMENT_FAULT" in
                missing-opcache) printf '{"php_version":"%s","jit":false,"gc_runs":0,"instrumented":false}' "$version" > "$probe.json";;
                malformed-gc) printf '{"php_version":"%s","opcache":false,"jit":false,"gc_runs":"0","instrumented":false}' "$version" > "$probe.json";;
                impossible-mode) printf '{"php_version":"%s","opcache":false,"jit":true,"gc_runs":0,"instrumented":false}' "$version" > "$probe.json";;
                *) printf '{"php_version":"%s","opcache":false,"jit":false,"gc_runs":0,"instrumented":false}' "$version" > "$probe.json";;
            esac
            printf '==1== Cachegrind, a high-precision tracing profiler\n==1== I refs: %s\n' "$count" >&2
            [ "$KCODE_TEST_MEASUREMENT_FAULT" = "duplicate-count" ] && printf '==1== I refs: %s\n' "$count" >&2
            exit 0
            SH);

        $result = $this->gate(['--update-baseline'], environment: ['KCODE_TEST_MEASUREMENT_FAULT' => $fault]);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString($reason, $result['stderr']);
        $this->assertFileDoesNotExist($this->projectRoot . '/instructions.json');

        $this->writeBaseline('8.4.29', ['work/plain' => ['instructions' => 250, 'ratio' => null], 'double/plain' => ['instructions' => 500, 'ratio' => 2.0]]);
        $before = file_get_contents($this->projectRoot . '/instructions.json');
        $result = $this->gate(['--json'], environment: ['KCODE_TEST_MEASUREMENT_FAULT' => $fault]);
        $this->assertSame(2, $result['exitCode'], $result['stderr']);
        $this->assertStringContainsString($reason, $result['stderr']);
        $this->assertSame($before, file_get_contents($this->projectRoot . '/instructions.json'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function unreliableMeasurements(): iterable
    {
        yield 'pair' => ['pair', 'different PHP versions'];
        yield 'campaign' => ['campaign', 'different PHP versions'];
        yield 'missing-opcache' => ['missing-opcache', 'left no runtime record'];
        yield 'malformed-gc' => ['malformed-gc', 'left no runtime record'];
        yield 'impossible-mode' => ['impossible-mode', 'reported on without OPcache'];
        yield 'duplicate-count' => ['duplicate-count', 'did not report a single valid instruction count'];
    }

    #[Test]
    public function failsALaneThatCostsMoreThanTheTolerance(): void
    {
        $this->writeBaseline(PHP_VERSION, ['work/plain' => ['instructions' => 200, 'ratio' => null], 'double/plain' => ['instructions' => 500, 'ratio' => 2.0]]);

        $result = $this->gate([]);

        $this->assertSame(1, $result['exitCode'], $result['stderr']);
        $this->assertMatchesRegularExpression('~work/plain\s+250 instructions\s+\+25\.00%\s+regressed~', $result['stdout']);
        $this->assertStringContainsString('perf:cachegrind failed (tolerance 1.0%)', $result['stdout']);
    }

    #[Test]
    public function reportsAnImprovementThatTheBaselineCanRecord(): void
    {
        $this->writeBaseline(PHP_VERSION, ['work/plain' => ['instructions' => 300, 'ratio' => null], 'double/plain' => ['instructions' => 500, 'ratio' => 2.0]]);

        $result = $this->gate([]);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertMatchesRegularExpression('~work/plain\s+250 instructions\s+-16\.67%\s+improved~', $result['stdout']);
        $this->assertStringContainsString('--update-baseline records it', $result['stdout']);
    }

    #[Test]
    public function comparesOnlyRatiosAcrossPhpVersions(): void
    {
        $this->writeBaseline('8.4.0', ['work/plain' => ['instructions' => 250, 'ratio' => null], 'double/plain' => ['instructions' => 400, 'ratio' => 2.0]]);

        $result = $this->gate(['--json']);

        $this->assertSame(2, $result['exitCode']);
        $evidence = json_decode($result['stdout'], true, 32, JSON_THROW_ON_ERROR);
        $this->assertIsArray($evidence);
        $this->assertSame('incomplete', $evidence['status']);
        $this->assertSame(['undecided', 'passed'], array_column($evidence['metrics']['lanes'], 'verdict'));
        $this->assertSame('8.4.0', $evidence['metrics']['baseline_php_version']);
    }

    #[Test]
    public function aLaneMissingFromTheBaselineIsUndecided(): void
    {
        $this->writeBaseline(PHP_VERSION, ['work/plain' => ['instructions' => 250, 'ratio' => null]]);

        $result = $this->gate([]);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('A lane is missing from the baseline', $result['stderr']);
    }

    /** @param list<string> $arguments */
    #[Test]
    #[DataProvider('refusals')]
    public function refusesWhatItCannotDecideWithExitTwo(array $arguments, ?string $benchmarks, string $message): void
    {
        if (null !== $benchmarks) {
            $this->configure($benchmarks);
        }

        $result = $this->gate($arguments);

        $this->assertSame(2, $result['exitCode'], $result['stdout']);
        $this->assertStringContainsString($message, $result['stderr']);
    }

    /** @return iterable<string, array{list<string>, string|null, string}> */
    public static function refusals(): iterable
    {
        yield 'no baseline' => [[], null, 'run kcode perf:cachegrind --update-baseline and commit the file after review'];
        yield 'unknown option' => [['--baseline=x.json'], null, 'Usage: kcode perf:cachegrind'];
        yield 'empty mode' => [['--mode='], null, 'Usage: kcode perf:cachegrind'];
        yield 'mode the plan lacks' => [['--mode=jit'], null, '--mode: jit is not one of performance.modes'];
        yield 'update of some modes' => [['--update-baseline', '--mode=plain'], null, '--update-baseline takes no other option'];
        yield 'update as JSON' => [['--update-baseline', '--json'], null, '--update-baseline takes no other option'];
        yield 'no benchmarks' => [[], '[]', 'Declare the benchmarks in the performance entry of devkit.php'];
        yield 'script outside the project' => [[], "['work' => ['script' => '../fakes/valgrind']]", 'performance.benchmarks.work: expected'];
        yield 'reference to itself' => [[], "['work' => ['script' => 'bench/work.php', 'reference' => 'work']]", 'the reference must be another benchmark'];
        yield 'failing workload' => [[], "['work' => ['script' => 'bench/work.php', 'arguments' => ['x', 'y']]]", 'A pass cost nothing'];
    }

    #[Test]
    public function needsValgrind(): void
    {
        unlink($this->fakes . '/valgrind');

        // The stand-ins only: no directory where a real Valgrind could be found.
        $result = $this->gate([], $this->fakes);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('Valgrind is not installed where PHP runs', $result['stderr']);
    }

    #[Test]
    public function measuresWithXdebugOffAndItsProbeInADirectoryOnlyTheUserCanEnter(): void
    {
        $log = $this->fakes . '/runs.log';
        file_put_contents($this->fakes . '/valgrind', <<<SH
            #!/bin/sh
            [ "\$1" = "--version" ] && { echo valgrind-3.22.0; exit 0; }
            for argument; do
                case "\$argument" in auto_prepend_file=*) probe="\${argument#auto_prepend_file=}";; esac
            done
            echo "XDEBUG_MODE=\$XDEBUG_MODE \$(stat -c %a "\$(dirname "\$probe")") \$probe" >> {$log}
            shift 3
            count=\$("\$@") || exit \$?
            printf '==1== Cachegrind, a high-precision tracing profiler\n==1== I   refs:      %s\n' "\$count" >&2
            SH);

        $result = $this->gate(['--update-baseline'], environment: ['XDEBUG_MODE' => 'coverage']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $runs = file($log, FILE_IGNORE_NEW_LINES);
        $this->assertIsArray($runs);
        $this->assertCount(4, $runs);
        foreach ($runs as $run) {
            $this->assertMatchesRegularExpression('~\AXDEBUG_MODE=off 700 /\S+/kcode-perf-[0-9a-f]{16}/probe\.php\z~', $run);
            $this->assertDirectoryDoesNotExist(\dirname(explode(' ', $run)[2]));
        }
    }

    #[Test]
    public function refusesARunThatLeftNoRuntimeRecord(): void
    {
        file_put_contents($this->fakes . '/valgrind', "#!/bin/sh\n[ \"\$1\" = \"--version\" ] && exit 0\necho '==1== Cachegrind, a high-precision tracing profiler' >&2\necho '==1== I refs: 5' >&2\n");

        $result = $this->gate([]);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('The measured process left no runtime record.', $result['stderr']);
    }

    #[Test]
    public function aFailedRunDoesNotPublishArbitraryToolOutput(): void
    {
        file_put_contents($this->fakes . '/valgrind', <<<'SH'
            #!/bin/sh
            [ "$1" = "--version" ] && exit 0
            echo 'private-workload-output' >&2
            exit 13
            SH);

        $result = $this->gate([]);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('failed (exit 13).', $result['stderr']);
        $this->assertStringNotContainsString('private-workload-output', $result['stderr']);
    }

    private function configure(string $benchmarks): void
    {
        file_put_contents($this->projectRoot . '/devkit.php', "<?php return ['performance' => ['benchmarks' => {$benchmarks}, 'modes' => ['plain'], 'instruction_baseline' => 'instructions.json']];\n");
    }

    /**
     * @param list<string>          $arguments
     * @param array<string, string> $environment
     *
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function gate(array $arguments, ?string $path = null, array $environment = []): array
    {
        return $this->kcode(['perf:cachegrind', ...$arguments], environment: ['PATH' => $path ?? $this->fakes . ':/usr/bin:/bin', 'KCODE_NO_PROVISION' => '1', ...$environment]);
    }

    /** @param array<string, array{instructions: int, ratio: float|null}> $lanes */
    private function writeBaseline(string $phpVersion, array $lanes): void
    {
        file_put_contents($this->projectRoot . '/instructions.json', new InstructionBaseline($phpVersion, $lanes)->toJson());
    }

    /** @return array<string, mixed> */
    private function baseline(): array
    {
        $decoded = json_decode((string) file_get_contents($this->projectRoot . '/instructions.json'), true, 8, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);

        return $decoded;
    }
}
