<?php

declare(strict_types=1);

namespace KaririCode\Devkit\ValueObject;

/**
 * Shapes understood by the devkit.php configuration readers.
 *
 * @internal
 */
enum ConfigurationValueShape: string
{
    case Boolean = 'boolean';
    case Integer = 'integer';
    case String = 'string';
    case StringList = 'a list of strings';
    case StringsByName = 'an array of strings by name';
    case ValuesByName = 'an array by name';
    case Array = 'array';
    case NonemptyString = 'a non-empty string';
    case Scalar = 'a scalar value';
    case AssociativeArray = 'an associative array';
    case ComposeService = 'an image name or a Compose service array';
}
