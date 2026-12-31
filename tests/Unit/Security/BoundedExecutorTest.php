<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Exception\InvalidBoundedExecutionBudgetException;
use KaririCode\Devkit\Exception\UnsupportedBoundedExecutionEnvironmentException;
use KaririCode\Devkit\Security\BoundedExecutor;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ExecutionBudget;
use KaririCode\Devkit\Security\ExecutionOutcome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(BoundedExecutor::class)]
#[CoversClass(BoundedResult::class)]
#[CoversClass(ExecutionBudget::class)]
#[CoversClass(ExecutionOutcome::class)]
#[CoversClass(InvalidBoundedExecutionBudgetException::class)]
#[CoversClass(UnsupportedBoundedExecutionEnvironmentException::class)]
final class BoundedExecutorTest extends TestCase
{
    protected function setUp(): void
    {
        if ('Linux' !== PHP_OS_FAMILY) {
            $this->markTestSkipped('Bounded executor currently supports Linux only.');
        }
    }

    #[Test]
    public function completedProcessPreservesExitCodeAndBothStreams(): void
    {
        $result = $this->runCode('echo "a"; fwrite(STDERR,"b"); exit(7);');
        $this->assertSame(ExecutionOutcome::Completed, $result->outcome);
        $this->assertSame(7, $result->exitCode);
        $this->assertSame('a', $result->stdout);
        $this->assertSame('b', $result->stderr);
    }

    #[Group('fail-closed')]
    #[Test]
    public function childEnvironmentIsExplicitAndNotInherited(): void
    {
        $previous = getenv('KCODE_TEST_CANARY');
        putenv('KCODE_TEST_CANARY=synthetic');

        try {
            $result = $this->runCode('echo getenv("KCODE_TEST_CANARY") === false ? "absent" : "present";');
            $this->assertSame('absent', $result->stdout);
            $result = $this->runCode('echo getenv("EXPLICIT");', environment: ['EXPLICIT' => 'yes']);
            $this->assertSame('yes', $result->stdout);
        } finally {
            putenv(false === $previous ? 'KCODE_TEST_CANARY' : 'KCODE_TEST_CANARY=' . $previous);
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function timeoutDiscardsPartialOutputEvenWithClosedPipes(): void
    {
        foreach (['echo "partial"; usleep(2000000);', 'fclose(STDOUT); fclose(STDERR); usleep(2000000);'] as $code) {
            $result = $this->runCode($code, timeoutMs: 100);
            $this->assertSame(ExecutionOutcome::Timeout, $result->outcome);
            $this->assertNull($result->exitCode);
            $this->assertSame('', $result->stdout);
            $this->assertSame('', $result->stderr);
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function outputBudgetIsCombinedAndExactLimitIsAllowed(): void
    {
        foreach (['echo str_repeat("a",1025);', 'fwrite(STDERR,str_repeat("b",1025));', 'echo str_repeat("a",512); fwrite(STDERR,str_repeat("b",513));'] as $code) {
            $result = $this->runCode($code);
            $this->assertSame(ExecutionOutcome::OutputLimit, $result->outcome);
            $this->assertNull($result->exitCode);
            $this->assertSame('', $result->stdout . $result->stderr);
        }
        $result = $this->runCode('echo str_repeat("a",512); fwrite(STDERR,str_repeat("b",512));');
        $this->assertSame(ExecutionOutcome::Completed, $result->outcome);
        $this->assertSame(1024, \strlen($result->stdout . $result->stderr));
    }

    #[Test]
    public function concurrentStreamsAreDrained(): void
    {
        $result = $this->runCode('for($i=0;$i<2000;$i++){fwrite(STDOUT,"a");fwrite(STDERR,"b");}', outputBytes: 4000);
        $this->assertSame(ExecutionOutcome::Completed, $result->outcome);
        $this->assertSame(str_repeat('a', 2000), $result->stdout);
        $this->assertSame(str_repeat('b', 2000), $result->stderr);
    }

    #[Group('fail-closed')]
    #[Test]
    public function missingExecutableDoesNotProduceACompletedResult(): void
    {
        $result = new BoundedExecutor()->execute(['/definitely-not-a-real-executable'], __DIR__, [], new ExecutionBudget(100, 1024));
        $this->assertSame(ExecutionOutcome::SpawnError, $result->outcome);
        $this->assertNull($result->exitCode);
    }

    #[Group('fail-closed')]
    #[Test]
    public function invalidBudgetIsRejectedBeforeSpawn(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->runCode('', timeoutMs: 0);
    }

    #[Test]
    public function refusesABudgetOutOfRangeBeforeARelativePath(): void
    {
        $refusals = [];
        foreach ([[[PHP_BINARY], __DIR__, 300_001, 1024], [[PHP_BINARY], __DIR__, 5000, 0], [[PHP_BINARY], __DIR__, 5000, 16_777_217],
            [['php'], 'relative', 0, 1024], [['php'], __DIR__, 5000, 1024], [[PHP_BINARY], 'tests', 5000, 1024],
            [[PHP_BINARY], '/definitely-not-a-directory', 5000, 1024]] as [$command, $directory, $timeoutMs, $outputBytes]) {
            try {
                new BoundedExecutor()->execute($command, $directory, [], new ExecutionBudget($timeoutMs, $outputBytes));
                $refusals[] = 'executed';
            } catch (InvalidArgumentException $exception) {
                $refusals[] = $exception->getMessage();
            }
        }

        $budget = 'Invalid execution budget.';
        $paths = 'Bounded execution requires Linux and absolute paths.';
        $this->assertSame([$budget, $budget, $budget, $budget, $paths, $paths, $paths], $refusals);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aProcessEndedByASignalIsNotACompletedRun(): void
    {
        $result = new BoundedExecutor()->execute(['/bin/sh', '-c', 'echo partial; kill -9 $$'], __DIR__, [], new ExecutionBudget(5000, 1024));
        $this->assertSame(ExecutionOutcome::IoError, $result->outcome);
        $this->assertNull($result->exitCode);
        $this->assertSame('', $result->stdout);
    }

    #[Test]
    public function aCancelledRunStartsNoProcess(): void
    {
        $marker = sys_get_temp_dir() . '/kcode-cancelled-' . bin2hex(random_bytes(8));
        $result = new BoundedExecutor(static fn(): bool => true)->execute([PHP_BINARY, '-n', '-r', 'touch($argv[1]);', '--', $marker], __DIR__, [], new ExecutionBudget(5000, 1024));
        $this->assertSame(ExecutionOutcome::Cancelled, $result->outcome);
        $this->assertFileDoesNotExist($marker);
    }

    #[Test]
    public function aRunCancelledWhileItRunsIsStopped(): void
    {
        $checks = 0;
        $executor = new BoundedExecutor(static function () use (&$checks): bool {
            return ++$checks > 1;
        });
        $started = hrtime(true);

        $result = $executor->execute([PHP_BINARY, '-n', '-r', 'usleep(3000000);'], __DIR__, [], new ExecutionBudget(5000, 1024));

        $this->assertSame(ExecutionOutcome::Cancelled, $result->outcome);
        $this->assertNull($result->exitCode);
        // Asked once before the process starts and once while it runs.
        $this->assertSame(2, $checks);
        // Stopped, not awaited: the process would sleep for 3 seconds.
        $this->assertLessThan(2.0, (hrtime(true) - $started) / 1e9);
    }

    /** @param array<string, string> $environment */
    private function runCode(string $code, int $timeoutMs = 5000, int $outputBytes = 1024, array $environment = []): BoundedResult
    {
        return new BoundedExecutor()->execute([PHP_BINARY, '-n', '-r', $code], __DIR__, $environment, new ExecutionBudget($timeoutMs, $outputBytes));
    }
}
