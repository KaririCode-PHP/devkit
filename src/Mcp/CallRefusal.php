<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

/**
 * Tells the agent why the server did not run a call, in a sentence the agent can correct the call by. A name that the
 * agent gave is repeated only when it has the form of an identifier.
 *
 * @internal
 */
final readonly class CallRefusal
{
    private function __construct(public string $message) {}

    /** @param string|null $name The name the call gives, or null when it gives none */
    public static function unknownTool(?string $name): self
    {
        return new self('Unknown tool: ' . (null === $name ? 'no name' : self::identifier($name)));
    }

    public static function argumentsNotObject(): self
    {
        return new self('The arguments of a tool call must be an object.');
    }

    public static function unknownArgument(string $tool, string $argument): self
    {
        return new self(\sprintf('The tool %s accepts no argument "%s".', self::identifier($tool), self::identifier($argument)));
    }

    /** The refusal of a value that the argument does not accept. */
    public static function invalidValue(ToolArgument $argument): self
    {
        return new self(\sprintf('The argument "%s" must be %s.', $argument->value, match ($argument) {
            ToolArgument::Filter => 'a string of 1 to 256 characters without control characters',
            ToolArgument::Suite => '1 to 64 letters, digits, dots, underscores or hyphens',
            ToolArgument::Profile => 'fast or standard',
        }));
    }

    private static function identifier(string $name): string
    {
        return 1 === preg_match('/\A[A-Za-z0-9_.-]{1,64}\z/', $name) ? $name : '(invalid name)';
    }
}
