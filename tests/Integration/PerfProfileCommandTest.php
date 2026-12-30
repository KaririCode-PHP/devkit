<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\AbstractPerformanceCommand;
use KaririCode\Devkit\Command\PerfProfileCommand;
use KaririCode\Devkit\Exception\InvalidPerfProfileRequestException;
use KaririCode\Devkit\Exception\PerformanceWorkspaceException;
use KaririCode\Devkit\Exception\PerfProfilerUnavailableException;
use KaririCode\Devkit\Performance\StackProfile;
use KaririCode\Devkit\Performance\StackProfileReader;
use KaririCode\Devkit\Performance\StackProfileRecord;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(PerfProfileCommand::class)]
#[CoversClass(AbstractPerformanceCommand::class)]
#[CoversClass(StackProfile::class)]
#[CoversClass(StackProfileReader::class)]
#[CoversClass(StackProfileRecord::class)]
#[CoversClass(InvalidPerfProfileRequestException::class)]
#[CoversClass(PerfProfilerUnavailableException::class)]
#[CoversClass(PerformanceWorkspaceException::class)]
final class PerfProfileCommandTest extends KcodeTestCase
{
    private const string BUSY = <<<'WORKLOAD'
        <?php
        function sampleWorkload(): void
        {
            $end = hrtime(true) + 150_000_000;
            while (hrtime(true) < $end) {
                hash('sha256', 'sample');
            }
        }
        echo 'private-output';
        sampleWorkload();
        WORKLOAD;

    #[Test]
    public function refusesToStartWhenTheProbeOrPrivateDirectoryIsUnavailable(): void
    {
        file_put_contents($this->projectRoot . '/busy.php', '<?php touch("unexpected");');
        $command = ['--no-docker', 'perf:profile', 'busy.php'];
        $blocked = $this->kcode($command, environment: ['TMPDIR' => $this->projectRoot . '/composer.json']);
        self::assertSame(2, $blocked['exitCode'], $blocked['stderr']);
        self::assertStringContainsString('Cannot create the directory', $blocked['stderr']);
        self::assertFileDoesNotExist($this->projectRoot . '/unexpected');

        $environment = $this->withUnreadable(\dirname(__DIR__, 2) . '/resources');
        $missing = $this->kcode($command, environment: $environment);
        self::assertSame(2, $missing['exitCode'], $missing['stderr']);
        self::assertStringContainsString('packaged Excimer probe is missing', $missing['stderr']);
        self::assertFileDoesNotExist($this->projectRoot . '/unexpected');
    }

    #[Test]
    public function listsTheHostProfilerAndRefusesAmbiguousOrInvalidPeriods(): void
    {
        self::assertStringContainsString('Collect real PHP stack samples', $this->kcode(['--help', '--json'])['stdout']);
        self::assertStringContainsString('perf:profile <script.php>', $this->kcode(['perf:profile', '--help'])['stdout']);
        file_put_contents($this->projectRoot . '/busy.php', '<?php touch("unexpected");');
        foreach ([[], ['busy.php', '--json', '--json'], ['busy.php', '--bad'], ['busy.php', '--period-ms=2', '--period-ms=3']] as $args) {
            $this->assertRefused($args, 'Usage:');
        }
        foreach (['', '1', '2.5', '1001', '2ms'] as $period) {
            $this->assertRefused(['busy.php', '--period-ms=' . $period], 'integer from 2 to 1000');
        }
        $this->assertRefused(['busy.php', '--docker'], 'requires --no-docker');
        self::assertFileDoesNotExist($this->projectRoot . '/unexpected');
    }

    #[Test]
    public function resolvesSymlinksBeforeCheckingTheProjectBoundary(): void
    {
        $outside = \dirname($this->projectRoot) . '/outside.php';
        file_put_contents($outside, '<?php touch("unexpected");');
        symlink($outside, $this->projectRoot . '/link.php');
        $this->assertRefused(['missing.php'], 'could not be resolved');
        foreach (['link.php', '../outside.php', 'composer.json'] as $file) {
            $this->assertRefused([$file], 'inside the current Composer project');
        }
        self::assertFileDoesNotExist($this->projectRoot . '/unexpected');
    }

    #[Test]
    public function refusesIncompleteMeasurementsWithoutForwardingWorkloadOutput(): void
    {
        $path = $this->projectRoot . '/busy.php';
        file_put_contents($path, '<?php echo "private-output"; exit(9);');
        if (! \extension_loaded('excimer')) {
            $this->assertRefused(['busy.php', '--json'], 'Excimer is not loaded');

            return;
        }
        $this->assertRefused(['busy.php', '--json'], 'status 9');
        file_put_contents($path, '<?php exit(124);');
        $this->assertRefused(['busy.php'], 'exceeded 30 seconds');
        file_put_contents($path, '<?php return;');
        $this->assertRefused(['busy.php', '--period-ms=1000'], 'No valid stack sample');
        file_put_contents($path, self::BUSY . "\nfile_put_contents(__FILE__, 'changed');");
        $this->assertRefused(['busy.php', '--period-ms=2'], 'workload changed');
        file_put_contents($path, self::BUSY . "\nregister_shutdown_function(static function (): void {\n"
            . "    unlink(dirname(ini_get('auto_prepend_file')) . '/profile.json');\n});");
        $this->assertRefused(['busy.php'], 'usable profile record');
    }

    #[Test]
    public function reportsNativeSamplesBoundToTheScriptAndDiscardsPrivateOutput(): void
    {
        if (! \extension_loaded('excimer')) {
            self::markTestSkipped('The native sampling test requires Excimer, installed in the quality job.');
        }
        file_put_contents($this->projectRoot . '/busy.php', self::BUSY);
        $result = $this->kcode(['--no-docker', 'perf:profile', 'busy.php', '--period-ms=2', '--json']);
        self::assertSame(0, $result['exitCode'], $result['stderr']);
        $record = json_decode($result['stdout'], associative: true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('collected', $record['status']);
        self::assertSame('perf:profile', $record['command']);
        self::assertSame('excimer', $record['provider']);
        self::assertSame(PHP_VERSION, $record['php_version']);
        self::assertSame(hash('sha256', self::BUSY), $record['workload_sha256']);
        self::assertSame(2, $record['period_ms']);
        self::assertGreaterThan(0, $record['sample_records']);
        self::assertSame($record['sample_records'], array_sum(array_column($record['stacks'], 'records')) + $record['dropped_records']);
        self::assertStringContainsString('sampleWorkload', $result['stdout']);
        self::assertStringNotContainsString('private-output', $result['stdout']);
        self::assertStringNotContainsString($this->projectRoot, $result['stdout']);

        $summary = $this->kcode(['--no-docker', 'perf:profile', 'busy.php']);
        self::assertSame(0, $summary['exitCode'], $summary['stderr']);
        self::assertStringContainsString('stack records with Excimer at 10 ms', $summary['stdout']);
    }

    #[Test]
    public function leavesNoVariableOfTheProbeToTheWorkload(): void
    {
        if (! \extension_loaded('excimer')) {
            self::markTestSkipped('The native sampling test requires Excimer, installed in the quality job.');
        }
        file_put_contents($this->projectRoot . '/busy.php', self::BUSY . "\nfile_put_contents(__DIR__ . '/variables', implode(' ', array_keys(get_defined_vars())));");

        $result = $this->kcode(['--no-docker', 'perf:profile', 'busy.php', '--period-ms=2']);

        self::assertSame(0, $result['exitCode'], $result['stderr']);
        $variables = explode(' ', (string) file_get_contents($this->projectRoot . '/variables'));
        self::assertSame([], array_diff($variables, ['_GET', '_POST', '_COOKIE', '_FILES', '_SERVER', '_ENV', '_REQUEST', 'argv', 'argc']));
    }

    /** @param list<string> $args */
    private function assertRefused(array $args, string $reason): void
    {
        $result = $this->kcode(['perf:profile', ...$args]);
        self::assertSame(2, $result['exitCode'], $result['stderr']);
        self::assertStringContainsString($reason, $result['stderr']);
        self::assertStringNotContainsString('private-output', $result['stderr']);
        self::assertSame('', $result['stdout']);
    }
}
