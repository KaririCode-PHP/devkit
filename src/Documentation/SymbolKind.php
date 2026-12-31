<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The kinds of named type that PHP declares, by the names that the documents use.
 *
 * @internal
 */
enum SymbolKind: string
{
    case Class_ = 'class';
    case Interface = 'interface';
    case Trait = 'trait';
    case Enum = 'enum';
}
