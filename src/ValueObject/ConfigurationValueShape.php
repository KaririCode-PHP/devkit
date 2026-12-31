<?php

declare(strict_types=1);

namespace KaririCode\Devkit\ValueObject;

/**
 * Names the shape that a setting of devkit.php must have, as the message that refuses another one says it.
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
