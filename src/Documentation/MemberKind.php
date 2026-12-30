<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What a declaration holds in its body.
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
