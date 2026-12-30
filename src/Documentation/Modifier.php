<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A PHP keyword that modifies a declaration, a member or a promoted parameter, in lower case.
 *
 * @internal
 */
enum Modifier: string
{
    case Public = 'public';
    case Protected = 'protected';
    case Private = 'private';
    case PublicSet = 'public(set)';
    case ProtectedSet = 'protected(set)';
    case PrivateSet = 'private(set)';
    case Static = 'static';
    case Final = 'final';
    case Abstract = 'abstract';
    case Readonly = 'readonly';
    case Var = 'var';
}
