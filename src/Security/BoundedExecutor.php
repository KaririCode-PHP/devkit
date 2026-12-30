<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use Closure;
use KaririCode\Devkit\Exception\InvalidBoundedExecutionBudgetException;
use KaririCode\Devkit\Exception\UnsupportedBoundedExecutionEnvironmentException;

/**
 * Host-only execution of independently trusted providers. Not a sandbox.
 *
 * @internal
 */
final readonly class BoundedExecutor
{
    /** @param (Closure(): bool)|null $cancel */
    public function __construct(private ?Closure $cancel = null) {}

    /**
     * @param non-empty-list<string> $command Absolute executable and arguments
     * @param array<string, string> $environment Explicit child environment; never inherited
     */
    public function execute(array $command, string $directory, array $environment, ExecutionBudget $budget): BoundedResult
    {
        $this->validate($command[0], $directory, $budget);
        if (! is_file($command[0]) || ! is_executable($command[0])) {
            return new BoundedResult(ExecutionOutcome::SpawnError, null, '', '');
        }

        if ($this->cancelled()) {
            return new BoundedResult(ExecutionOutcome::Cancelled, null, '', '');
        }

        $deadline = hrtime(true) + $budget->timeoutMs * 1_000_000;
        $process = @proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory, $environment);

        return \is_resource($process)
            ? $this->supervise($process, [$pipes[0], $pipes[1], $pipes[2]], $deadline, $budget->outputBytes)
            : new BoundedResult(ExecutionOutcome::SpawnError, null, '', '');
    }

    /** The budget is checked first, then the host and the paths. */
    private function validate(string $executable, string $directory, ExecutionBudget $budget): void
    {
        if ($budget->timeoutMs < 1 || $budget->timeoutMs > 300_000 || $budget->outputBytes < 1 || $budget->outputBytes > 16_777_216) {
            throw InvalidBoundedExecutionBudgetException::outsideSupportedRange();
        }
        if ('Linux' !== PHP_OS_FAMILY || ! str_starts_with($executable, '/') || ! is_dir($directory) || ! str_starts_with($directory, '/')) {
            throw UnsupportedBoundedExecutionEnvironmentException::requiresLinuxAndAbsolutePaths();
        }
    }

    private function cancelled(): bool
    {
        return $this->cancel instanceof \Closure && ($this->cancel)();
    }

    /**
     * Collects the output of a started process and ends the process when it did not complete.
     * @param resource $process
     * @param array{resource, resource, resource} $pipes Its standard input, output and error
     */
    private function supervise($process, array $pipes, int $deadline, int $limit): BoundedResult
    {
        fclose($pipes[0]);
        $outcome = ExecutionOutcome::IoError;
        $stdout = '';
        $stderr = '';
        $exitCode = null;

        try {
            if (stream_set_blocking($pipes[1], false) && stream_set_blocking($pipes[2], false)) {
                [$outcome, $exitCode, $stdout, $stderr] = $this->collect($process, [$pipes[1], $pipes[2]], $deadline, $limit);
            }
        } finally {
            if (ExecutionOutcome::Completed !== $outcome) {
                // SIGKILL is limited to the direct child. No descendant-tree guarantee.
                if (proc_get_status($process)['running']) {
                    proc_terminate($process, 9);
                }
            }
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }

        // Partial data is not valid provider evidence. Do not expose it on errors.
        return ExecutionOutcome::Completed === $outcome
            ? new BoundedResult($outcome, $exitCode, $stdout, $stderr)
            : new BoundedResult($outcome, null, '', '');
    }

    /**
     * Reads both streams until the run ends.
     * @param resource $process
     * @param array{resource, resource} $streams Standard output and standard error
     * @return array{ExecutionOutcome, ?int, string, string} The outcome, the exit code of a completed run, and both outputs
     */
    private function collect($process, array $streams, int $deadline, int $limit): array
    {
        $output = ['', ''];
        while (true) {
            $ended = $this->ended($process, $streams, $deadline);
            if (null !== $ended) {
                return [$ended[0], $ended[1], $output[0], $output[1]];
            }
            $failed = $this->read($streams, $deadline, $limit, $output);
            if ($failed instanceof ExecutionOutcome) {
                return [$failed, null, $output[0], $output[1]];
            }
        }
    }

    /**
     * The outcome once the run is cancelled, past its deadline, or exited with both streams read to their end.
     * @param resource $process
     * @param array{resource, resource} $streams
     * @return array{ExecutionOutcome, ?int}|null Null while the run goes on
     */
    private function ended($process, array $streams, int $deadline): ?array
    {
        if ($this->cancelled()) {
            return [ExecutionOutcome::Cancelled, null];
        }
        if (hrtime(true) >= $deadline) {
            return [ExecutionOutcome::Timeout, null];
        }
        $status = proc_get_status($process);
        if (! $status['running'] && feof($streams[0]) && feof($streams[1])) {
            return $status['exitcode'] >= 0
                ? [ExecutionOutcome::Completed, $status['exitcode']]
                : [ExecutionOutcome::IoError, null];
        }

        return null;
    }

    /**
     * Waits up to 10 ms for output and appends what arrives to the output of its stream.
     * @param array{resource, resource} $streams Standard output and standard error
     * @param array{string, string} $output What each stream wrote so far
     * @return ExecutionOutcome|null The outcome of a failed read or of output over the limit; null otherwise
     */
    private function read(array $streams, int $deadline, int $limit, array &$output): ?ExecutionOutcome
    {
        $read = [];
        if (! feof($streams[0])) {
            $read[] = $streams[0];
        }
        if (! feof($streams[1])) {
            $read[] = $streams[1];
        }
        if ([] === $read) {
            usleep(1000);

            return null;
        }
        $write = null;
        $except = null;
        $wait = min(10_000, max(0, intdiv($deadline - hrtime(true), 1000)));
        if (false === @stream_select($read, $write, $except, 0, $wait)) {
            return ExecutionOutcome::IoError;
        }
        foreach ($read as $stream) {
            $remaining = $limit - \strlen($output[0]) - \strlen($output[1]);
            $chunk = fread($stream, max(1, min(8192, $remaining + 1)));
            if (false === $chunk) {
                return ExecutionOutcome::IoError;
            }
            if (\strlen($chunk) > $remaining) {
                return ExecutionOutcome::OutputLimit;
            }
            $output[$stream === $streams[0] ? 0 : 1] .= $chunk;
        }

        return null;
    }
}
