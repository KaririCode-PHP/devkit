<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Core\TerminalOutput;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Mcp\CommandLauncher;
use KaririCode\Devkit\Mcp\McpProtocol;
use KaririCode\Devkit\Mcp\McpServer;
use KaririCode\Devkit\Mcp\ToolCatalog;
use Override;

use const STDERR;
use const STDIN;
use const STDOUT;

/**
 * Serves the safe kcode commands to an AI agent over the Model Context Protocol, on standard input and output (`kcode
 * mcp`). Each tool call runs one kcode command as a child of this launcher, in the project the server was started in.
 *
 * @internal
 */
final class McpCommand extends AbstractCommand
{
    private const string INSTRUCTIONS = 'kcode runs the quality, security and documentation gates of this PHP project. '
        . 'Start with quality, analyse or test; read exit_code and passed, then the report, whose tool outputs name file and line. '
        . 'The tools run the project\'s code: use them only in a project the user trusts. '
        . 'Commands that change files, manage containers or scan applications are not exposed: ask the user to run them.';

    /** @param string $launcher The kcode launcher every tool call runs: the PHAR, or bin/kcode */
    public function __construct(private readonly string $launcher) {}

    #[Override]
    public function name(): string
    {
        return 'mcp';
    }

    #[Override]
    public function description(): string
    {
        return 'Serve the safe kcode commands to AI agents over the Model Context Protocol (stdio)';
    }

    #[Override]
    public function help(): void
    {
        $this->line('Usage: kcode [--docker|--no-docker] mcp');
        $this->line('Serves MCP on standard input and output until the client closes standard input.');
        $this->line(\sprintf('Protocol revisions: %s, and the handshake of %s.', McpProtocol::REVISION, implode(', ', McpProtocol::HANDSHAKE_REVISIONS)));
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        if ([] !== $arguments) {
            $this->error('mcp takes no argument; see kcode mcp --help.');

            return 2;
        }

        TerminalOutput::send(STDERR, 'kcode MCP server: serving the tools on stdio.' . \PHP_EOL);

        return new McpServer(new McpProtocol(new ToolCatalog(), $this->commands($devkit)->run(...), Devkit::version(), self::INSTRUCTIONS), STDIN, STDOUT)->serve();
    }

    /**
     * Runs each command in the project root and in the execution mode of this server; outside a project the child
     * reports that no project was found.
     */
    private function commands(Devkit $devkit): CommandLauncher
    {
        try {
            return new CommandLauncher(
                new ProcessExecutor($devkit->context()->projectRoot),
                $this->launcher,
                [$devkit->executor()->isContainerized() ? '--docker' : '--no-docker'],
            );
        } catch (DevkitException) {
            return new CommandLauncher(new ProcessExecutor(getcwd() ?: '.'), $this->launcher, []);
        }
    }
}
