<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Security\BoundedExecutor;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ExecutionOutcome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(BoundedExecutor::class)]
#[CoversClass(BoundedResult::class)]
#[CoversClass(ExecutionOutcome::class)]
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

    #[Test]
    public function missingExecutableDoesNotProduceACompletedResult(): void
    {
        $result = new BoundedExecutor()->execute(['/definitely-not-a-real-executable'], __DIR__, [], 100, 1024);
        $this->assertSame(ExecutionOutcome::SpawnError, $result->outcome);
        $this->assertNull($result->exitCode);
    }

    #[Test]
    public function invalidBudgetIsRejectedBeforeSpawn(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->runCode('', timeoutMs: 0);
    }

    /** @param array<string, string> $environment */
    private function runCode(string $code, int $timeoutMs = 5000, int $outputBytes = 1024, array $environment = []): BoundedResult
    {
        return new BoundedExecutor()->execute([PHP_BINARY, '-n', '-r', $code], __DIR__, $environment, $timeoutMs, $outputBytes);
    }
}
