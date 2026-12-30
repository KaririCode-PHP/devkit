<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\TerminalOutput;
use KaririCode\Devkit\Exception\InvalidDocumentationSourceException;
use KaririCode\Devkit\Exception\UnexpectedDocumentationPolicyArgumentException;
use KaririCode\Devkit\Exception\UnreadableDocumentationSourceException;
use KaririCode\Devkit\Exception\UnreadableKnowledgeArtifactException;
use KaririCode\Devkit\Exception\UnusableDocumentationSourceException;

use const PHP_EOL;
use const STDERR;
use const STDOUT;

use Throwable;

/**
 * Runs the command that the command line names, once the toolchain or the container it needs is ready, and returns its
 * exit status.
 *
 * It also answers `--help`, `--version` and a command it does not know. After the name of a command, `--help` prints
 * the help of that command and runs nothing; a command that forwards its arguments to another program takes it only as
 * the first of them.
 *
 * @internal
 *
 * @since 1.0.0
 */
final class Application
{
    /** The global options, as `kcode --help --json` lists them. */
    private const array OPTIONS = [
        ['name' => '--help', 'alias' => '-h', 'description' => 'Show the help; with --json, this command list as JSON'],
        ['name' => '--version', 'alias' => '-V', 'description' => 'Show the version'],
        ['name' => '--docker', 'alias' => null, 'description' => 'Run tools inside the PHP container (KCODE_DOCKER=1)'],
        ['name' => '--no-docker', 'alias' => null, 'description' => 'Run tools on the host even when devkit.php enables Docker'],
    ];

    /** The options that ask for help. */
    private const array HELP = ['--help', '-h'];

    /** @var array<string, AbstractCommand> */
    private array $commands = [];

    public function __construct(
        private readonly Devkit $devkit,
    ) {}

    public function register(AbstractCommand $command): void
    {
        $this->commands[$command->name()] = $command;
    }

    /** @param list<string> $argv Raw $argv from CLI. */
    public function run(array $argv): int
    {
        // Strip script name
        array_shift($argv);

        if ([] === $argv || $this->isHelp($argv)) {
            $this->printHelp($argv);

            return 0;
        }

        if ($this->isVersion($argv)) {
            $this->printVersion();

            return 0;
        }

        $commandName = array_shift($argv);
        $command = $this->commands[$commandName] ?? null;

        if (null === $command) {
            TerminalOutput::write(STDERR, "\033[31m✗\033[0m Unknown command: {$commandName}" . PHP_EOL);
            TerminalOutput::write(STDERR, "  Run \033[1mkcode --help\033[0m for available commands." . PHP_EOL);

            return 1;
        }

        try {
            if ($this->asksForHelp($command, $argv)) {
                $command->help();

                return 0;
            }

            $preparationExitCode = $this->prepare($command, $argv);

            if (0 !== $preparationExitCode) {
                TerminalOutput::write(STDERR, "\033[31m✗\033[0m Toolchain preparation failed (exit {$preparationExitCode})." . PHP_EOL);

                return self::failureStatus($command, $argv, $preparationExitCode);
            }

            return $command->execute($this->devkit, $argv);
        } catch (Throwable $exception) {
            TerminalOutput::write(STDERR, "\033[31m✗\033[0m " . self::failureText($exception) . PHP_EOL);

            return self::failureStatus($command, $argv, 1);
        }
    }

    // ── Internals ─────────────────────────────────────────────────

    /** @param list<string> $arguments */
    private static function failureStatus(AbstractCommand $command, array $arguments, int $status): int
    {
        return $command instanceof QualityScriptCommand ? $command->incomplete($arguments) : $status;
    }

    /** Names the argument or the file that a refusal is about, when a terminal can show it, and never what a file holds. */
    private static function failureText(Throwable $exception): string
    {
        $context = match (true) {
            $exception instanceof UnreadableKnowledgeArtifactException,
            $exception instanceof InvalidDocumentationSourceException,
            $exception instanceof UnusableDocumentationSourceException,
            $exception instanceof UnreadableDocumentationSourceException => self::shown($exception->path),
            $exception instanceof UnexpectedDocumentationPolicyArgumentException => 1 === preg_match('/\A(?:--[a-z][a-z0-9-]{0,40}|--min=[0-9]{0,3})\z/', $exception->argument) ? $exception->argument : null,
            default => null,
        };

        return null === $context ? $exception->getMessage() : rtrim($exception->getMessage(), '.') . ': ' . $context;
    }

    /** The path as it is, when it is short and a terminal can show each of its characters; null otherwise. */
    private static function shown(?string $path): ?string
    {
        return 1 === preg_match('/\A[^\p{C}\p{Zl}\p{Zp}]{1,512}\z/u', $path ?? '') ? $path : null;
    }

    /**
     * Prepare what the command needs: the toolchain, or only the container.
     *
     * @param list<string> $argv The arguments of the command
     */
    private function prepare(AbstractCommand $command, array $argv): int
    {
        $json = $command->supportsJson() && \in_array('--json', $argv, true);
        $prepares = $command->requiresToolchain() || $command->requiresContainer();

        if ($json && $prepares) {
            // Standard output carries the JSON document only: provisioning, runtime diagnostics and tools write to standard error.
            ini_set('display_errors', 'stderr');
            // A command that prepares nothing runs no tool, and reads the project only when it executes.
            $this->devkit->useExecutor($this->devkit->executor()->withAttachedOutputOnStderr());
        }

        return match (true) {
            $command->requiresToolchain() => $this->devkit->prepareToolchain($json ? $this->progressOnStderr(...) : $this->progress(...)),
            $command->requiresContainer() => $this->devkit->prepareContainer(),
            default => 0,
        };
    }

    /** Report a provisioning step (e.g. "Installing the toolchain ..."). */
    private function progress(string $message): void
    {
        TerminalOutput::write(STDOUT, "\033[36m⚙\033[0m {$message}" . PHP_EOL);
    }

    /** Report a provisioning step when standard output is reserved for a JSON document. */
    private function progressOnStderr(string $message): void
    {
        TerminalOutput::write(STDERR, "⚙ {$message}" . PHP_EOL);
    }

    /**
     * Whether the arguments of a command ask for its help: `--help` or `-h` before a `--`, or only first for a
     * command that forwards its arguments to another program.
     *
     * @param list<string> $argv The arguments after the command name
     */
    private function asksForHelp(AbstractCommand $command, array $argv): bool
    {
        $end = array_search('--', $argv, true);
        $options = false === $end ? $argv : \array_slice($argv, 0, $end);
        $asking = $command->forwardsArguments() ? \array_slice($options, 0, 1) : $options;

        return [] !== array_intersect($asking, self::HELP);
    }

    /** @param list<string> $argv */
    private function isHelp(array $argv): bool
    {
        return \in_array($argv[0] ?? '', [...self::HELP, 'help'], true);
    }

    /** @param list<string> $argv */
    private function isVersion(array $argv): bool
    {
        return \in_array($argv[0] ?? '', ['--version', '-V'], true);
    }

    private function printVersion(): void
    {
        TerminalOutput::write(STDOUT, \sprintf(
            "\033[1mKaririCode Devkit\033[0m %s" . PHP_EOL,
            Devkit::version(),
        ));
    }

    /** @param list<string> $argv */
    private function printHelp(array $argv): void
    {
        if (\in_array('--json', $argv, true)) {
            $this->printCatalog();

            return;
        }

        $this->printUsage();
    }

    /**
     * The command list as one JSON document, for tools and agents that read it instead of the help text.
     */
    private function printCatalog(): void
    {
        $commands = [];

        foreach ($this->commands as $name => $command) {
            $commands[] = [
                'name' => $name,
                'description' => $command->description(),
                'toolchain' => $command->requiresToolchain(),
                'container' => $command->requiresContainer(),
                'json' => $command->supportsJson(),
            ];
        }

        TerminalOutput::send(STDOUT, json_encode([
            'schema_version' => '1.0',
            'name' => 'kcode',
            'version' => Devkit::version(),
            'options' => self::OPTIONS,
            'commands' => $commands,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    private function printUsage(): void
    {
        $this->printVersion();
        TerminalOutput::write(STDOUT, PHP_EOL);
        TerminalOutput::write(STDOUT, "\033[33mUsage:\033[0m" . PHP_EOL);
        TerminalOutput::write(STDOUT, '  kcode <command> [options] [arguments]' . PHP_EOL . PHP_EOL);
        TerminalOutput::write(STDOUT, "\033[33mAvailable commands:\033[0m" . PHP_EOL);

        $maxLen = 0;

        foreach ($this->commands as $name => $command) {
            $maxLen = max($maxLen, \strlen($name));
        }

        foreach ($this->commands as $name => $command) {
            TerminalOutput::write(STDOUT, \sprintf(
                "  \033[32m%-{$maxLen}s\033[0m  %s" . PHP_EOL,
                $name,
                $command->description(),
            ));
        }

        TerminalOutput::write(STDOUT, PHP_EOL);
        TerminalOutput::write(STDOUT, "\033[33mOptions:\033[0m" . PHP_EOL);
        TerminalOutput::write(STDOUT, "  \033[32m-h, --help\033[0m     Show this help" . PHP_EOL);
        TerminalOutput::write(STDOUT, "  \033[32m-V, --version\033[0m  Show version" . PHP_EOL);
        TerminalOutput::write(STDOUT, "  \033[32m--docker\033[0m       Run tools inside the PHP container (KCODE_DOCKER=1)" . PHP_EOL);
        TerminalOutput::write(STDOUT, "  \033[32m--no-docker\033[0m    Run tools on the host even when devkit.php enables Docker" . PHP_EOL);
    }
}
