<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use Closure;
use InvalidArgumentException;

/** Host-only execution of independently trusted providers. Not a sandbox. */
final readonly class BoundedExecutor implements ProviderProcessExecutor
{
    /** @param (Closure(): bool)|null $cancel */
    public function __construct(private ?Closure $cancel = null)
    {
    }

    /**
     * @param non-empty-list<string> $command Absolute executable and arguments
     * @param array<string, string> $environment Explicit child environment; never inherited
     */
    #[\Override]
    public function execute(array $command, string $directory, array $environment, int $timeoutMs, int $outputBytes): BoundedResult
    {
        if ($timeoutMs < 1 || $timeoutMs > 300_000 || $outputBytes < 1 || $outputBytes > 16_777_216) {
            throw new InvalidArgumentException('Invalid execution budget.');
        }
        if ('Linux' !== PHP_OS_FAMILY || ! str_starts_with($command[0], '/') || ! is_dir($directory) || ! str_starts_with($directory, '/')) {
            throw new InvalidArgumentException('Bounded execution requires Linux and absolute paths.');
        }
        if (! is_file($command[0]) || ! is_executable($command[0])) {
            return new BoundedResult(ExecutionOutcome::SpawnError, null, '', '');
        }

        if (null !== $this->cancel && ($this->cancel)()) {
            return new BoundedResult(ExecutionOutcome::Cancelled, null, '', '');
        }

        $deadline = hrtime(true) + $timeoutMs * 1_000_000;
        $process = @proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory, $environment);
        if (! \is_resource($process)) {
            return new BoundedResult(ExecutionOutcome::SpawnError, null, '', '');
        }

        fclose($pipes[0]);
        $outcome = ExecutionOutcome::IoError;
        $stdout = '';
        $stderr = '';
        $exitCode = null;

        try {
            if (stream_set_blocking($pipes[1], false) && stream_set_blocking($pipes[2], false)) {
                [$outcome, $exitCode] = $this->collect($process, $pipes[1], $pipes[2], $deadline, $outputBytes, $stdout, $stderr);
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
     * @param resource $process
     * @param resource $out
     * @param resource $err
     * @return array{ExecutionOutcome, ?int}
     */
    private function collect($process, $out, $err, int $deadline, int $limit, string &$stdout, string &$stderr): array
    {
        while (true) {
            if (null !== $this->cancel && ($this->cancel)()) {
                return [ExecutionOutcome::Cancelled, null];
            }
            if (hrtime(true) >= $deadline) {
                return [ExecutionOutcome::Timeout, null];
            }
            $status = proc_get_status($process);
            if (! $status['running'] && feof($out) && feof($err)) {
                return $status['exitcode'] >= 0
                    ? [ExecutionOutcome::Completed, $status['exitcode']]
                    : [ExecutionOutcome::IoError, null];
            }
            $read = [];
            if (! feof($out)) {
                $read[] = $out;
            }
            if (! feof($err)) {
                $read[] = $err;
            }
            if ([] === $read) {
                usleep(1000);

                continue;
            }
            $write = null;
            $except = null;
            $wait = min(10_000, max(0, intdiv($deadline - hrtime(true), 1000)));
            if (false === @stream_select($read, $write, $except, 0, $wait)) {
                return [ExecutionOutcome::IoError, null];
            }
            foreach ($read as $stream) {
                $remaining = $limit - \strlen($stdout) - \strlen($stderr);
                $chunk = fread($stream, max(1, min(8192, $remaining + 1)));
                if (false === $chunk) {
                    return [ExecutionOutcome::IoError, null];
                }
                if (\strlen($chunk) > $remaining) {
                    return [ExecutionOutcome::OutputLimit, null];
                }
                if ($stream === $out) {
                    $stdout .= $chunk;
                } else {
                    $stderr .= $chunk;
                }
            }
        }
    }
}
