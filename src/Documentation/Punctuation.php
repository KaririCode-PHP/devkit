<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use PhpToken;

/**
 * Names the PHP tokens of one character, which the readers of declarations look for. PhpToken identifies them by the
 * code of the character and gives them no name. Their text does not tell them apart: a brace in an interpolated string
 * is part of another token.
 *
 * @internal
 */
final readonly class Punctuation
{
    public const int OPENING_PARENTHESIS = 40;
    public const int CLOSING_PARENTHESIS = 41;
    public const int COMMA = 44;
    public const int COLON = 58;
    public const int SEMICOLON = 59;
    public const int EQUALS = 61;
    public const int OPENING_BRACKET = 91;
    public const int CLOSING_BRACKET = 93;
    public const int OPENING_BRACE = 123;
    public const int CLOSING_BRACE = 125;

    /** How a token changes the depth in parentheses, brackets, braces and attributes: 1, -1 or 0. */
    public static function depthChange(PhpToken $token): int
    {
        return match (true) {
            $token->is([self::OPENING_PARENTHESIS, self::OPENING_BRACKET, T_ATTRIBUTE]) => 1,
            $token->is([self::CLOSING_PARENTHESIS, self::CLOSING_BRACKET]) => -1,
            default => self::braceDepthChange($token),
        };
    }

    /** How a token changes the depth in braces only: 1, -1 or 0. */
    public static function braceDepthChange(PhpToken $token): int
    {
        return match (true) {
            $token->is([self::OPENING_BRACE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) => 1,
            $token->is(self::CLOSING_BRACE) => -1,
            default => 0,
        };
    }
}
