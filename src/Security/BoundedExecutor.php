<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use Closure;
use KaririCode\Devkit\Exception\InvalidBoundedExecutionBudgetException;
use KaririCode\Devkit\Exception\UnsupportedBoundedExecutionEnvironmentException;

/**
 * Runs the executable of a provider on this host and ends it once it passes a limit of its budget or the caller cancels
 * it. It is no sandbox: the caller has to trust the executable.
 *
 * @internal
 */
final readonly class BoundedExecutor
{
    /** The signal by its number: PHP names it in the pcntl extension, which Devkit does not require. */
    private const int SIGKILL = 9;

    /** The longest wait for output before the deadline and the cancellation are looked at again. */
    private const int WAIT_US = 10_000;

    /** The wait for the end of a process that has closed both streams, before its status is looked at again. */
    private const int EXIT_WAIT_US = 1_000;

    private const int CHUNK_BYTES = 8192;

    private const int NS_PER_MS = 1_000_000;
    private const int NS_PER_US = 1_000;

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
            return BoundedResult::incomplete(ExecutionOutcome::SpawnError);
        }

        if ($this->cancelled()) {
            return BoundedResult::incomplete(ExecutionOutcome::Cancelled);
        }

        $deadline = hrtime(true) + $budget->timeoutMs * self::NS_PER_MS;
        $process = @proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory, $environment);

        return \is_resource($process)
            ? $this->supervise($process, [$pipes[0], $pipes[1], $pipes[2]], $deadline, $budget->outputBytes)
            : BoundedResult::incomplete(ExecutionOutcome::SpawnError);
    }

    /** The budget is checked first, then the host and the paths. */
    private function validate(string $executable, string $directory, ExecutionBudget $budget): void
    {
        if ($budget->timeoutMs < 1 || $budget->timeoutMs > ExecutionBudget::MAX_TIMEOUT_MS || $budget->outputBytes < 1 || $budget->outputBytes > ExecutionBudget::MAX_OUTPUT_BYTES) {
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
        $result = BoundedResult::incomplete(ExecutionOutcome::IoError);

        try {
            if (stream_set_blocking($pipes[1], false) && stream_set_blocking($pipes[2], false)) {
                $result = $this->collect($process, [$pipes[1], $pipes[2]], $deadline, $limit);
            }
        } finally {
            if (ExecutionOutcome::Completed !== $result->outcome) {
                // SIGKILL is limited to the direct child. No descendant-tree guarantee.
                if (proc_get_status($process)['running']) {
                    proc_terminate($process, self::SIGKILL);
                }
            }
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }

        return $result;
    }

    /**
     * Reads both streams until the run ends.
     * @param resource $process
     * @param array{resource, resource} $streams Standard output and standard error
     */
    private function collect($process, array $streams, int $deadline, int $limit): BoundedResult
    {
        $output = ['', ''];
        while (true) {
            $ended = $this->ended($process, $streams, $deadline, $output);
            if ($ended instanceof BoundedResult) {
                return $ended;
            }
            $failed = $this->read($streams, $deadline, $limit, $output);
            if ($failed instanceof ExecutionOutcome) {
                return BoundedResult::incomplete($failed);
            }
        }
    }

    /**
     * The result once the run is cancelled, past its deadline, or exited with both streams read to their end; null
     * while the run goes on.
     * @param resource $process
     * @param array{resource, resource} $streams
     * @param array{string, string} $output What each stream wrote so far
     */
    private function ended($process, array $streams, int $deadline, array $output): ?BoundedResult
    {
        if ($this->cancelled()) {
            return BoundedResult::incomplete(ExecutionOutcome::Cancelled);
        }
        if (hrtime(true) >= $deadline) {
            return BoundedResult::incomplete(ExecutionOutcome::Timeout);
        }
        $status = proc_get_status($process);
        if ($status['running'] || ! feof($streams[0]) || ! feof($streams[1])) {
            return null;
        }

        return $status['exitcode'] >= 0
            ? new BoundedResult(ExecutionOutcome::Completed, $status['exitcode'], $output[0], $output[1])
            : BoundedResult::incomplete(ExecutionOutcome::IoError);
    }

    /**
     * Waits for output, at most WAIT_US, and appends what arrives to the output of its stream.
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
            usleep(self::EXIT_WAIT_US);

            return null;
        }
        $write = null;
        $except = null;
        $wait = min(self::WAIT_US, max(0, intdiv($deadline - hrtime(true), self::NS_PER_US)));
        if (false === @stream_select($read, $write, $except, 0, $wait)) {
            return ExecutionOutcome::IoError;
        }
        foreach ($read as $stream) {
            $remaining = $limit - \strlen($output[0]) - \strlen($output[1]);
            $chunk = fread($stream, max(1, min(self::CHUNK_BYTES, $remaining + 1)));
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
