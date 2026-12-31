<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

/**
 * Describes one kcode command to the agent that may call it, and turns a call into the command line.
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
     * The kcode arguments of a call, with the values the agent gave, or why the tool does not take them.
     *
     * @param array<array-key, mixed> $values By the name of the argument
     * @return list<string>|CallRefusal
     */
    public function commandLine(array $values): array|CallRefusal
    {
        $line = $this->command;

        foreach (array_keys($values) as $key) {
            $argument = ToolArgument::tryFrom((string) $key);

            if (null === $argument || ! \in_array($argument, $this->arguments, true)) {
                return CallRefusal::unknownArgument($this->name, (string) $key);
            }

            $option = $argument->option($values[$key]);

            if (null === $option) {
                return CallRefusal::invalidValue($argument);
            }

            $line[] = $option;
        }

        return $line;
    }
}
