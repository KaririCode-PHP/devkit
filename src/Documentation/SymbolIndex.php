<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Finds the declarations of a project by name, in any case, as PHP does.
 *
 * @internal
 */
final readonly class SymbolIndex
{
    /** @var array<string, non-empty-list<Symbol>> */
    private array $symbols;

    /** @param list<Symbol> $symbols */
    public function __construct(array $symbols)
    {
        $index = [];
        foreach ($symbols as $symbol) {
            $index[strtolower($symbol->name)][] = $symbol;
        }
        $this->symbols = $index;
    }

    /** @return array<string, non-empty-list<Symbol>> Every declaration, by its name in lower case, in name order */
    public function byName(): array
    {
        $symbols = $this->symbols;
        ksort($symbols, SORT_STRING);

        return $symbols;
    }

    /** @return list<Symbol> Every declaration of the name */
    public function named(string $name): array
    {
        return $this->symbols[strtolower($name)] ?? [];
    }

    /** The one declaration of the name when it is of the kind, or why there is none. */
    public function find(string $name, SymbolKind $kind): Symbol|CompositionProblem
    {
        $matches = $this->named($name);

        return match (true) {
            [] === $matches => CompositionProblem::OutsideInventory,
            1 !== \count($matches) => CompositionProblem::Ambiguous,
            $kind !== $matches[0]->kind => CompositionProblem::KindMismatch,
            default => $matches[0],
        };
    }
}
