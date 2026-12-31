<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\TerminalOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TerminalOutput::class)]
final class TerminalOutputTest extends TestCase
{
    #[Test]
    public function removesTheControlSequencesOfATerminal(): void
    {
        $this->assertSame('Tests: 3, Failures: 1', TerminalOutput::plain("\033[30;42mTests: 3\033[0m, \033[2KFailures: 1\033[?25h"));
        $this->assertSame('plain text', TerminalOutput::plain('plain text'));
    }

    /** `kcode --help | head -1` ends the pipe after the first line. */
    #[Test]
    public function saysNothingToAReaderThatIsGone(): void
    {
        $reader = proc_open([PHP_BINARY, '-r', ''], [0 => ['pipe', 'r']], $pipes);
        $this->assertIsResource($reader);
        while (proc_get_status($reader)['running']) {
            usleep(1000);
        }

        $before = error_get_last();
        TerminalOutput::write($pipes[0], "\033[1mline\033[0m\n");
        TerminalOutput::send($pipes[0], "bytes\n");

        $this->assertSame($before, error_get_last());
        fclose($pipes[0]);
        proc_close($reader);
    }

    /** What was not written for another reason stays visible, or a truncated report would look whole. */
    #[Test]
    public function keepsTheNoticeOfAnyOtherFailure(): void
    {
        if (! is_writable('/dev/full')) {
            $this->markTestSkipped('This system has no device that is always full.');
        }
        $program = 'require $argv[1]; ' . TerminalOutput::class . '::send(fopen("/dev/full", "w"), "report");';
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'log_errors=0', '-r', $program, '--', \dirname(__DIR__, 3) . '/vendor/autoload.php'], [2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);

        $this->assertStringContainsString('No space left on device', (string) stream_get_contents($pipes[2]));
        fclose($pipes[2]);
        proc_close($process);
    }

    #[Test]
    public function writesWithoutColoursWhereNoTerminalIs(): void
    {
        $stream = fopen('php://memory', 'w+');
        $this->assertIsResource($stream);

        TerminalOutput::write($stream, "\033[32m✓\033[0m done\n");
        TerminalOutput::send($stream, "\033[0m");
        rewind($stream);

        $this->assertSame("✓ done\n\033[0m", stream_get_contents($stream));
    }
}
