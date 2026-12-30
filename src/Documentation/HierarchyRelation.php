<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * How a declaration reaches another one of its hierarchy; `root` is the declaration itself.
 *
 * @internal
 */
enum HierarchyRelation: string
{
    case Root = 'root';
    case Extends = 'extends';
    case Implements = 'implements';
    case Uses = 'uses';

    /** The kind of declaration the relation leads to from a declaration of the given kind. */
    public function target(SymbolKind $kind): SymbolKind
    {
        return match ($this) {
            self::Root => $kind,
            self::Extends => SymbolKind::Interface === $kind ? SymbolKind::Interface : SymbolKind::Class_,
            self::Implements => SymbolKind::Interface,
            self::Uses => SymbolKind::Trait,
        };
    }
}
