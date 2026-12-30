<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

use KaririCode\Devkit\Core\AssuranceProfile;
use KaririCode\Devkit\Core\Decoded;

/**
 * Names the arguments an agent may give a tool, and turns the value of one into the kcode option of its name.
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

    /** The kcode option that carries a value the agent gave; null when the argument does not accept the value. */
    public function option(mixed $value): ?string
    {
        // No argument accepts an empty text, so a value that is no text is refused as one.
        $text = Decoded::string($value) ?? '';
        $accepts = match ($this) {
            // A filter has no control character.
            self::Filter => 1 === preg_match('/\A[^\x00-\x1f\x7f]{1,' . self::MAX_FILTER_LENGTH . '}\z/u', $text),
            self::Suite => 1 === preg_match('/\A' . self::SUITE_NAME . '\z/', $text),
            self::Profile => AssuranceProfile::tryFrom($text) instanceof AssuranceProfile,
        };

        return $accepts ? '--' . $this->value . '=' . $text : null;
    }
}
