<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What a name inside a native type is: a type of the language, a name that depends on the declaration that
 * holds it (`self`, `parent`, `static`), or the name of a class-like declaration.
 *
 * @internal
 */
enum TypeAtomKind: string
{
    case Builtin = 'builtin';
    case Contextual = 'contextual';
    case ClassLike = 'class-like';
}
