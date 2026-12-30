<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\ValueObject\ToolResult;

use const STDERR;
use const STDIN;
use const STDOUT;

/**
 * Runs the programs that kcode calls, on the host or in the container of the project, and captures what they answer.
 *
 * It finds the binary of a tool in this order:
 *   1. `.kcode/vendor/bin/` (toolchain installed by kcode)
 *   2. Project-local `vendor/bin/` (composer-installed tools)
 *   3. Global PATH (system-wide tool installations; host mode only)
 *
 * When built with a ContainerRuntime (`--docker`), a command runs through `docker compose exec` in the PHP container,
 * unless its caller keeps it on the host. The project is mounted at the same absolute path, so commands need no path
 * translation.
 *
 * @internal
 *
 * @since 1.0.0
 */
final readonly class ProcessExecutor
{
    /** Exit status of a command that could not be started, as a shell reports it. */
    public const int NOT_FOUND = 127;

    /** Exit status of a command killed at its time limit, as timeout(1) reports it. */
    public const int TIMED_OUT = 124;

    /** The signal by its number: PHP names it in the pcntl extension, which Devkit does not require. */
    private const int SIGKILL = 9;

    private const int CHUNK_BYTES = 8192;

    /** The longest wait for output: one second. */
    private const int WAIT_US = 1_000_000;

    /** The nanoseconds of a second, as hrtime() counts them. */
    private const int SECOND = 1_000_000_000;

    /** The nanoseconds of a microsecond. */
    private const int MICROSECOND = 1_000;

    /**
     * @param bool $attachedOutputToStderr Send the standard output of attached commands to standard error, so that
     *                                     the standard output of kcode carries nothing but a JSON document
     */
    public function __construct(
        private string $workingDirectory,
        private ?ContainerRuntime $container = null,
        private bool $attachedOutputToStderr = false,
    ) {}

    /** The same executor, with the standard output of attached commands sent to standard error. */
    public function withAttachedOutputOnStderr(): self
    {
        return new self($this->workingDirectory, $this->container, true);
    }

    public function workingDirectory(): string
    {
        return $this->workingDirectory;
    }

    /** Whether commands run inside the project's PHP container. */
    public function isContainerized(): bool
    {
        return $this->container instanceof ContainerRuntime;
    }

    /**
     * Execute a command and capture the result.
     *
     * With a time limit, a command still running when it passes is killed (SIGKILL, the direct child
     * only) and the result is `timedOut`, with exit code 124. In container mode the killed process is the
     * `docker compose exec` client; what it started in the container ends on its own.
     *
     * @param list<string>  $command        Full command with arguments.
     * @param bool          $inContainer    Wrap with `docker compose exec` when containerized.
     * @param int|null      $timeoutSeconds The time limit in seconds, at least 1; none when null
     */
    public function execute(string $toolName, array $command, bool $inContainer = true, ?int $timeoutSeconds = null): ToolResult
    {
        $command = $this->prepare($command, $inContainer, false);
        $start = hrtime(true);

        $process = @proc_open(
            $command,
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            $this->workingDirectory,
        );

        if (! \is_resource($process)) {
            return new ToolResult(
                toolName: $toolName,
                exitCode: self::NOT_FOUND,
                stdout: '',
                stderr: 'Failed to spawn process: ' . implode(' ', $command),
                elapsedSeconds: 0.0,
            );
        }

        fclose($pipes[0]);

        $deadline = null === $timeoutSeconds ? null : self::deadline($start, $timeoutSeconds);
        $output = $this->drain($pipes[1], $pipes[2], $deadline);

        if ($output->timedOut) {
            proc_terminate($process, self::SIGKILL);
        }

        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);
        $elapsed = (hrtime(true) - $start) / self::SECOND;

        return new ToolResult(
            toolName: $toolName,
            exitCode: $output->timedOut ? self::TIMED_OUT : $exitCode,
            stdout: $output->stdout,
            stderr: $output->stderr,
            elapsedSeconds: round($elapsed, ToolResult::DECIMALS),
            timedOut: $output->timedOut,
        );
    }

    /**
     * Run a command attached to the terminal (live output, interactive input).
     *
     * @param list<string> $command
     * @param bool         $inContainer Wrap with `docker compose exec` when containerized.
     * @param bool         $interactive Allocate a TTY in the container (only when STDIN is a terminal).
     * @return int Exit code (127, with a line on standard error, when the process cannot be spawned)
     */
    public function passthru(array $command, bool $inContainer = true, bool $interactive = false): int
    {
        $command = $this->prepare($command, $inContainer, $interactive && stream_isatty(STDIN));

        $process = @proc_open($command, [0 => STDIN, 1 => $this->attachedOutputToStderr ? STDERR : STDOUT, 2 => STDERR], $pipes, $this->workingDirectory);

        if (! \is_resource($process)) {
            TerminalOutput::write(STDERR, "\033[31m✗\033[0m Cannot start \"{$command[0]}\". Check that it is installed and that this user may run it." . PHP_EOL);

            return self::NOT_FOUND;
        }

        return proc_close($process);
    }

    /**
     * Start the PHP container when commands are containerized and it is not running.
     *
     * @return int 0 when the container is running (or not needed), the `docker compose up` exit code otherwise
     */
    public function ensureContainer(): int
    {
        if (! $this->container instanceof ContainerRuntime) {
            return 0;
        }

        $status = $this->execute('docker', $this->container->status(), false);

        if ($status->success && '' !== trim($status->stdout)) {
            return 0;
        }

        return $this->passthru($this->container->up(), false);
    }

    /**
     * Resolve a tool binary path using the three-tier strategy.
     *
     * In container mode the global PATH tier is skipped: a binary on the
     * host PATH does not exist inside the container.
     *
     * @param string $vendorBin Relative path like "vendor/bin/phpunit"
     */
    public function resolveBinary(string $vendorBin): ?string
    {
        $basename = basename($vendorBin);

        // Tier 1: .kcode/vendor/bin/ — tools installed by `kcode init`
        // This is the primary resolution path for the kcode toolchain.
        $kcodeBin = $this->workingDirectory . '/.kcode/vendor/bin/' . $basename;
        if (ProjectFiles::exists($kcodeBin) && is_executable($kcodeBin)) {
            return $kcodeBin;
        }

        // Tier 2: Project-local vendor binary (e.g. package has devkit as require-dev)
        $localBin = $this->workingDirectory . '/' . $vendorBin;
        if (ProjectFiles::exists($localBin) && is_executable($localBin)) {
            return $localBin;
        }

        if ($this->container instanceof ContainerRuntime) {
            return null;
        }

        // Tier 3: Global PATH, searched without a shell
        return ExecutableSearch::onPath($basename);
    }

    /**
     * @param list<string> $command
     * @return list<string>
     */
    private function prepare(array $command, bool $inContainer, bool $interactive): array
    {
        return $inContainer && $this->container instanceof ContainerRuntime
            ? $this->container->exec($command, $interactive)
            : $command;
    }

    /**
     * Read stdout and stderr concurrently until both reach EOF, or until the deadline passes.
     *
     * Reading one pipe to EOF before the other deadlocks as soon as the child
     * fills the second pipe's buffer (64 KiB on Linux): the child blocks on
     * write while the parent blocks on read. Multiplexing with stream_select()
     * keeps both pipes flowing.
     *
     * @param resource $stdoutPipe
     * @param resource $stderrPipe
     * @param int|null $deadline The hrtime() reading after which reading stops; none when null
     */
    private function drain($stdoutPipe, $stderrPipe, ?int $deadline): CapturedOutput
    {
        stream_set_blocking($stdoutPipe, false);
        stream_set_blocking($stderrPipe, false);

        $buffers = ['stdout' => '', 'stderr' => ''];
        $open = ['stdout' => $stdoutPipe, 'stderr' => $stderrPipe];

        while ([] !== $open) {
            $wait = self::wait($deadline);

            if (0 === $wait) {
                return new CapturedOutput($buffers['stdout'], $buffers['stderr'], timedOut: true);
            }

            $read = array_values($open);
            $write = null;
            $except = null;
            if (false === stream_select($read, $write, $except, 0, $wait)) {
                break;
            }

            $this->readPipes($open, $buffers);
        }

        return new CapturedOutput($buffers['stdout'], $buffers['stderr'], timedOut: false);
    }

    /**
     * @param array<string, resource> $open
     * @param array<string, string> $buffers
     */
    private function readPipes(array &$open, array &$buffers): void
    {
        foreach ($open as $name => $pipe) {
            $chunk = fread($pipe, self::CHUNK_BYTES);

            if (\is_string($chunk) && '' !== $chunk) {
                $buffers[$name] .= $chunk;
            }

            if (feof($pipe)) {
                unset($open[$name]);
            }
        }
    }

    /** The hrtime() reading at which a command that started at another one has had its time. */
    private static function deadline(int $start, int $timeoutSeconds): int
    {
        return $start + $timeoutSeconds * self::SECOND;
    }

    /** The stream_select() wait in microseconds: WAIT_US, or what is left before the deadline if less, rounded up; 0 once it has passed. */
    private static function wait(?int $deadline): int
    {
        return null === $deadline
            ? self::WAIT_US
            : min(self::WAIT_US, max(0, intdiv($deadline - hrtime(true) + self::MICROSECOND - 1, self::MICROSECOND)));
    }
}
