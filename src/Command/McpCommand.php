<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\InvalidMcpToolCallException;
use KaririCode\Devkit\Mcp\McpProtocol;
use KaririCode\Devkit\Mcp\McpServer;
use KaririCode\Devkit\Mcp\ToolCatalog;
use KaririCode\Devkit\ValueObject\ToolResult;
use Override;

use const PHP_BINARY;
use const STDERR;
use const STDIN;
use const STDOUT;

/**
 * `kcode mcp`: serves the safe kcode commands to an AI agent over the Model Context Protocol, on standard
 * input and output. Each tool call runs one kcode command as a child of this launcher, in the project
 * the server was started in.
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

        fwrite(STDERR, 'kcode MCP server: serving the tools on stdio.' . \PHP_EOL);

        return new McpServer(new McpProtocol(new ToolCatalog(), $this->runner($devkit), Devkit::version(), self::INSTRUCTIONS), STDIN, STDOUT)->serve();
    }

    /**
     * Runs one kcode command line as a child of the launcher, in the project root, in the execution mode
     * of this server; outside a project the child reports that no project was found.
     *
     * @return \Closure(list<string>): ToolResult
     */
    private function runner(Devkit $devkit): \Closure
    {
        try {
            $root = $devkit->context()->projectRoot;
            $mode = [$devkit->executor()->isContainerized() ? '--docker' : '--no-docker'];
        } catch (DevkitException) {
            $root = (string) getcwd();
            $mode = [];
        }

        $executor = new ProcessExecutor($root);
        $launcher = $this->launcher;

        return static function (array $command) use ($executor, $launcher, $mode): ToolResult {
            $arguments = Decoded::stringList($command) ?? throw InvalidMcpToolCallException::commandNotStringList();

            return $executor->execute('kcode', [PHP_BINARY, $launcher, ...$mode, ...$arguments], false);
        };
    }
}
