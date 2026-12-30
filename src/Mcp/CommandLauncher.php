<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\ValueObject\ToolResult;

use const PHP_BINARY;

/**
 * Runs the kcode command of a tool call as a child of the launcher that the server runs from.
 *
 * @internal
 */
final readonly class CommandLauncher
{
    /**
     * @param ProcessExecutor $executor Starts the child in the directory the command is about
     * @param string          $launcher The kcode launcher: the PHAR, or bin/kcode
     * @param list<string>    $options  What each command line starts with: the execution mode of the server, when it has a project
     */
    public function __construct(
        private ProcessExecutor $executor,
        private string $launcher,
        private array $options,
    ) {}

    /** @param list<string> $command The kcode arguments of the call */
    public function run(array $command): ToolResult
    {
        return $this->executor->execute('kcode', [PHP_BINARY, $this->launcher, ...$this->options, ...$command], inContainer: false);
    }
}
