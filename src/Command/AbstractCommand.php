<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\TerminalOutput;
use KaririCode\Devkit\ValueObject\Refusal;
use KaririCode\Devkit\ValueObject\ToolResult;

use const PHP_EOL;
use const STDERR;
use const STDIN;
use const STDOUT;

/**
 * Gives the commands of kcode what they share: how they present themselves, how they print and how they read their
 * options.
 *
 * @internal
 *
 * @since 1.0.0
 */
abstract class AbstractCommand
{
    /** The width of the lines above and below the title of a command. */
    private const int RULER_WIDTH = 60;

    /** The answers that confirm a question, in English and in Portuguese. */
    private const array CONFIRMING = ['y', 'yes', 'sim', 's'];

    abstract public function name(): string;

    abstract public function description(): string;

    /** @param list<string> $arguments Raw CLI arguments after command name. */
    abstract public function execute(Devkit $devkit, array $arguments): int;

    /**
     * Whether the command runs toolchain binaries.
     *
     * When true, Application prepares the toolchain first: it starts the container in `--docker` mode and
     * provisions `.kcode/` in a project that adopted Devkit.
     *
     * @since 1.2.0
     */
    public function requiresToolchain(): bool
    {
        return false;
    }

    /**
     * Whether the command must reach the PHP container in `--docker` mode.
     *
     * @since 1.2.0
     */
    public function requiresContainer(): bool
    {
        return $this->requiresToolchain();
    }

    /**
     * Whether the command prints its result as one JSON document on standard output when given `--json`.
     * Application then sends its own messages, and the output of provisioning, to standard error.
     */
    public function supportsJson(): bool
    {
        return false;
    }

    /**
     * The exit status when kcode could not prepare what the command needs, or when the command threw an exception. A
     * command whose status 1 says that a check found something gives 2 instead: it is incomplete.
     *
     * @param list<string> $arguments Raw CLI arguments after command name.
     * @param int          $status    The status of what failed
     */
    public function failed(array $arguments, int $status): int
    {
        return $status;
    }

    /**
     * Print what `kcode <command> --help` shows: the usage line and the description. Application calls it
     * instead of execute() whenever the arguments ask for help, before it prepares a toolchain or a container,
     * so asking for help never runs the command.
     */
    public function help(): void
    {
        $this->line('Usage: ' . $this->usage());
        $this->line();
        $this->line($this->description());
    }

    /**
     * Whether the command hands its arguments to another program, as `run`, `exec` and `evidence` do. For such
     * a command only a `--help` right after its name asks for its help; a later one belongs to that program.
     */
    public function forwardsArguments(): bool
    {
        return false;
    }

    /** The synopsis that follows "Usage:" in the help, such as `kcode clean [--all]`. */
    protected function usage(): string
    {
        return 'kcode ' . $this->name();
    }

    // ── Output Helpers ────────────────────────────────────────────

    protected function info(string $message): void
    {
        TerminalOutput::write(STDOUT, "\033[32m✓\033[0m {$message}" . PHP_EOL);
    }

    protected function warning(string $message): void
    {
        TerminalOutput::write(STDOUT, "\033[33m⚠\033[0m {$message}" . PHP_EOL);
    }

    protected function error(string $message): void
    {
        TerminalOutput::write(STDERR, "\033[31m✗\033[0m {$message}" . PHP_EOL);
    }

    /** Prints why the command does not do what it was asked, and returns the status it ends with. */
    protected function refuse(Refusal $refusal, int $exitCode): int
    {
        $this->error($refusal->reason);

        return $exitCode;
    }

    protected function line(string $message = ''): void
    {
        TerminalOutput::write(STDOUT, $message . PHP_EOL);
    }

    /**
     * Print the JSON report of the tools a command ran, and return the exit code of the command.
     *
     * @param list<ToolResult> $results The tools that ran, in the order of the run
     * @param array<string, string> $skipped The tools that did not run, each with the reason; empty when it is not installed
     */
    protected function printToolReport(string $command, int $exitCode, array $results, array $skipped = []): int
    {
        TerminalOutput::send(STDOUT, json_encode(ToolReportRecord::fields($command, $exitCode, $results, $skipped), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);

        return $exitCode;
    }

    protected function banner(string $title): void
    {
        $ruler = str_repeat('─', self::RULER_WIDTH);
        $this->line("\033[36m{$ruler}\033[0m");
        $this->line("\033[1m  {$title}\033[0m");
        $this->line("\033[36m{$ruler}\033[0m");
    }

    protected function section(string $title): void
    {
        $this->line();
        $this->line("\033[33m  {$title}\033[0m");
        $this->line();
    }

    /**
     * Interactive yes/no confirmation via STDIN.
     *
     * @param bool $default Default answer when user presses Enter without input.
     */
    protected function confirm(string $question, bool $default = false): bool
    {
        $hint = $default ? '[Y/n]' : '[y/N]';
        TerminalOutput::write(STDOUT, "\033[33m?\033[0m {$question} {$hint} ");

        // The end of the input answers nothing, as Enter does.
        $line = fgets(STDIN);
        $input = false === $line ? '' : trim($line);

        if ('' === $input) {
            return $default;
        }

        return \in_array(strtolower($input), self::CONFIRMING, true);
    }

    // ── Argument Helpers ──────────────────────────────────────────

    /** @param list<string> $arguments */
    protected function hasFlag(array $arguments, string ...$flags): bool
    {
        return array_any($flags, fn(string $flag): bool => \in_array($flag, $arguments, true));
    }

    /**
     * Extract --key=value from arguments.
     *
     * @param list<string> $arguments
     */
    protected function option(array $arguments, string $key, ?string $default = null): ?string
    {
        $prefix = "--{$key}=";

        foreach ($arguments as $arg) {
            if (str_starts_with($arg, $prefix)) {
                return substr($arg, \strlen($prefix));
            }
        }

        return $default;
    }

    /**
     * Return arguments that are not flags (--xxx).
     *
     * @param list<string> $arguments
     * @return list<string>
     */
    protected function positional(array $arguments): array
    {
        return array_values(array_filter(
            $arguments,
            static fn(string $arg): bool => ! str_starts_with($arg, '--'),
        ));
    }

    /**
     * Filter arguments to pass through to underlying tool.
     *
     * @param list<string> $arguments
     * @param list<string> $consume Flags consumed by the command itself.
     * @return list<string>
     */
    protected function passthrough(array $arguments, array $consume = []): array
    {
        return array_values(array_filter(
            $arguments,
            static fn(string $arg): bool => ! \in_array($arg, $consume, true),
        ));
    }
}
