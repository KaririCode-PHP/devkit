<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What the PHP tokenizer says of an example: it parses, it does not, or it has no opening tag to parse from.
 *
 * @internal
 */
enum ExampleSyntax: string
{
    case Parsed = 'parsed';
    case Invalid = 'invalid';
    case Fragment = 'fragment';
}
