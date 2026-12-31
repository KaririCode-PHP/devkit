<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use Generator;
use KaririCode\Devkit\Documentation\CompositionProblem;
use KaririCode\Devkit\Documentation\Hierarchy;
use KaririCode\Devkit\Documentation\HierarchyIssue;
use KaririCode\Devkit\Documentation\HierarchyRelation;
use KaririCode\Devkit\Documentation\Symbol;
use KaririCode\Devkit\Documentation\SymbolIndex;
use KaririCode\Devkit\Documentation\SymbolKind;

/**
 * Follows what each PHP type of a project extends, implements and uses, to every class, interface and trait that it
 * reaches. A relation that cannot be followed, such as one to a type of another package or one that closes a cycle, is
 * reported with the reason.
 *
 * @internal
 */
final class DocumentationHierarchy
{
    /**
     * @param list<Symbol> $symbols
     * @return list<Hierarchy>
     */
    public function build(array $symbols): array
    {
        $scope = new DocumentationCompositionScope(new SymbolIndex($symbols));

        return array_map(fn(Symbol $symbol): Hierarchy => $this->hierarchy($symbol, $scope), $symbols);
    }

    private function hierarchy(Symbol $symbol, DocumentationCompositionScope $scope): Hierarchy
    {
        $reached = [];
        $issues = [];
        if (1 === \count($scope->index->named($symbol->name))) {
            $this->visit($symbol, $scope, $reached, $issues);
        } else {
            $issues[] = new HierarchyIssue($symbol->name, HierarchyRelation::Root, $symbol->name, CompositionProblem::Ambiguous);
        }

        return new Hierarchy(
            name: $symbol->name,
            ancestors: $this->names($reached, SymbolKind::Class_),
            interfaces: $this->names($reached, SymbolKind::Interface),
            traits: $this->names($reached, SymbolKind::Trait),
            issues: $issues,
        );
    }

    /**
     * @param array<string, Symbol> $reached
     * @param list<HierarchyIssue> $issues
     */
    private function visit(Symbol $symbol, DocumentationCompositionScope $scope, array &$reached, array &$issues): void
    {
        $scope = $scope->enter(strtolower($symbol->name));
        foreach ($this->relations($symbol) as $relation => $name) {
            $target = $scope->index->find($name, $relation->target($symbol->kind));
            $key = strtolower($name);
            if ($target instanceof Symbol && isset($scope->active[$key])) {
                $target = CompositionProblem::Cycle;
            }
            if ($target instanceof CompositionProblem) {
                $issues[] = new HierarchyIssue($symbol->name, $relation, $name, $target);

                continue;
            }
            if (isset($reached[$key])) {
                continue;
            }

            $reached[$key] = $target;
            $this->visit($target, $scope, $reached, $issues);
        }
    }

    /** @return Generator<HierarchyRelation, string> The full name each relation of the declaration leads to */
    private function relations(Symbol $symbol): Generator
    {
        foreach ($symbol->resolved->extends as $name) {
            yield HierarchyRelation::Extends => $name;
        }
        foreach ($symbol->resolved->implements as $name) {
            yield HierarchyRelation::Implements => $name;
        }
        foreach ($symbol->resolved->traitUses as $use) {
            foreach ($use->names as $name) {
                yield HierarchyRelation::Uses => $name;
            }
        }
    }

    /**
     * @param array<string, Symbol> $reached
     * @return list<string>
     */
    private function names(array $reached, SymbolKind $kind): array
    {
        $names = [];
        foreach ($reached as $symbol) {
            if ($kind === $symbol->kind) {
                $names[] = $symbol->name;
            }
        }

        return $names;
    }
}
