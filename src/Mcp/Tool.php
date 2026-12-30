<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

use KaririCode\Devkit\Exception\InvalidMcpToolCallException;

/**
 * One kcode command an agent may call.
 *
 * @internal
 */
final readonly class Tool
{
    /**
     * @param string $title The name a person reads
     * @param list<string> $command The kcode arguments each call starts with
     * @param list<ToolArgument> $arguments The arguments a call may give, in the order the tool lists them
     * @param bool $printsJson Whether the standard output of the command is a JSON document
     */
    public function __construct(
        public string $name,
        public string $title,
        public string $description,
        public array $command,
        public ToolEffect $effect,
        public array $arguments = [],
        public bool $printsJson = false,
    ) {}

    /**
     * The kcode arguments of a call, with the values the agent gave.
     *
     * @param array<array-key, mixed> $values By the name of the argument
     * @return list<string>
     * @throws InvalidMcpToolCallException When the tool has no such argument, or the argument does not accept its value
     */
    public function commandLine(array $values): array
    {
        $line = $this->command;

        foreach (array_keys($values) as $key) {
            $argument = ToolArgument::tryFrom((string) $key);

            if (null === $argument || ! \in_array($argument, $this->arguments, true)) {
                throw InvalidMcpToolCallException::unknownArgument($this->name, (string) $key);
            }

            $line[] = $argument->option($values[$key]);
        }

        return $line;
    }
}
