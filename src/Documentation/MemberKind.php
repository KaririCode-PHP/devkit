<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The kinds of member that a PHP type declares in its body, by the names that the documents use.
 *
 * @internal
 */
enum MemberKind: string
{
    case Method = 'method';
    case Property = 'property';
    case Constant = 'constant';
    case EnumCase = 'enum-case';
}
