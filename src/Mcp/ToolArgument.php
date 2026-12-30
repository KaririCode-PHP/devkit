<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidMcpToolCallException;

/**
 * An argument an agent may give a tool. Each becomes the kcode option of its name.
 *
 * @internal
 */
enum ToolArgument: string
{
    case Filter = 'filter';
    case Suite = 'suite';
    case Profile = 'profile';

    /** The longest filter, in characters. */
    public const int MAX_FILTER_LENGTH = 256;

    /** The name of a test suite, as a pattern without its anchors. */
    public const string SUITE_NAME = '[A-Za-z0-9_.-]{1,64}';

    /** The assurance profiles an agent may choose. */
    public const array PROFILES = ['fast', 'standard'];

    /**
     * The kcode option that carries a value the agent gave.
     *
     * @throws InvalidMcpToolCallException When the argument does not accept the value
     */
    public function option(mixed $value): string
    {
        // No argument accepts an empty text, so a value that is no text is refused as one.
        $text = Decoded::string($value) ?? '';

        return '--' . $this->value . '=' . match ($this) {
            // A filter has no control character.
            self::Filter => 1 === preg_match('/\A[^\x00-\x1f\x7f]{1,' . self::MAX_FILTER_LENGTH . '}\z/u', $text) ? $text : throw InvalidMcpToolCallException::filterInvalid(),
            self::Suite => 1 === preg_match('/\A' . self::SUITE_NAME . '\z/', $text) ? $text : throw InvalidMcpToolCallException::suiteInvalid(),
            self::Profile => \in_array($text, self::PROFILES, true) ? $text : throw InvalidMcpToolCallException::profileInvalid(),
        };
    }
}
