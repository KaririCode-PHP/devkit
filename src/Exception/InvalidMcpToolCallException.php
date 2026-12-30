<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Protocol;

/**
 * An agent called an unknown MCP tool or passed it an argument it does not accept.
 *
 * @internal
 */
final class InvalidMcpToolCallException extends InvalidArgumentException implements Protocol
{
    private function __construct(string $message)
    {
        parent::__construct($message, 19442);
    }

    /** @param string|null $name The name the call gives, or null when it gives none */
    public static function unknownTool(?string $name): self
    {
        return new self('Unknown tool: ' . (null === $name ? 'no name' : self::identifier($name)));
    }

    public static function unknownArgument(string $name, string $argument): self
    {
        return new self(\sprintf('The tool %s accepts no argument "%s".', self::identifier($name), self::identifier($argument)));
    }

    public static function filterInvalid(): self
    {
        return new self('The argument "filter" must be a string of 1 to 256 characters without control characters.');
    }

    public static function suiteInvalid(): self
    {
        return new self('The argument "suite" must be 1 to 64 letters, digits, dots, underscores or hyphens.');
    }

    public static function profileInvalid(): self
    {
        return new self('The argument "profile" must be fast or standard.');
    }

    public static function argumentsNotObject(): self
    {
        return new self('The arguments of a tool call must be an object.');
    }

    public static function commandNotStringList(): self
    {
        return new self('The tool command must be a list of strings.');
    }

    private static function identifier(string $name): string
    {
        return 1 === preg_match('/\A[A-Za-z0-9_.-]{1,64}\z/', $name) ? $name : '(invalid name)';
    }
}
