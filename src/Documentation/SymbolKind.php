<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What a named PHP declaration is.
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
