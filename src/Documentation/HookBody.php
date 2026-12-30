<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * How a property hook gives its body: an expression after an arrow, a block, or none.
 *
 * @internal
 */
enum HookBody: string
{
    case Expression = 'expression';
    case Block = 'block';
    case Abstract = 'abstract';
}
