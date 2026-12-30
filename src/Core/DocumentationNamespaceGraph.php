<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\Dependency;
use KaririCode\Devkit\Documentation\DependencyStatus;
use KaririCode\Devkit\Documentation\NamespaceGraph;
use KaririCode\Devkit\Documentation\NamespaceMetrics;
use KaririCode\Devkit\Documentation\ReferenceCount;
use KaririCode\Devkit\Documentation\ReferenceGraph;
use KaririCode\Devkit\Documentation\Symbol;
use KaririCode\Devkit\Documentation\SymbolKind;

/**
 * Sums up the dependencies between the declarations of a project by namespace, and measures how each namespace is
 * coupled to the others. A namespace is an exact name: one below it is another one.
 *
 * @internal
 */
final class DocumentationNamespaceGraph
{
    /**
     * @param list<Symbol> $symbols
     * @param list<Dependency> $edges
     */
    public function build(array $symbols, array $edges): NamespaceGraph
    {
        $groups = $this->groups($symbols);
        $graph = $this->graph($edges);
        // The first declaration of a namespace gives it its name.
        $names = array_map(fn(array $group): string => $this->namespaceOf($group[0]->name), $groups);
        $nodes = [];
        $links = [];
        foreach ($groups as $key => $group) {
            $nodes[] = $this->metrics($names[$key], $group, $graph->incoming($key), $graph->outgoing($key));
            $targets = $graph->targets[$key] ?? [];
            ksort($targets, SORT_STRING);
            foreach ($targets as $target => $count) {
                $links[] = new ReferenceCount($names[$key], $names[$target], $count);
            }
        }

        return new NamespaceGraph($nodes, $links, new DocumentationDependencyCycles()->find(array_values($names), $graph));
    }

    /**
     * The declarations of each namespace, by its lower-case name, in name order.
     *
     * @param list<Symbol> $symbols
     * @return array<string, non-empty-list<Symbol>>
     */
    private function groups(array $symbols): array
    {
        $groups = [];
        foreach ($symbols as $symbol) {
            $groups[strtolower($this->namespaceOf($symbol->name))][] = $symbol;
        }
        ksort($groups, SORT_STRING);

        return $groups;
    }

    /**
     * The internal references from one namespace to another, by lower-case names.
     *
     * @param list<Dependency> $edges
     */
    private function graph(array $edges): ReferenceGraph
    {
        $targets = [];
        foreach ($edges as $edge) {
            $from = strtolower($this->namespaceOf($edge->from));
            $to = strtolower($this->namespaceOf($edge->to));
            if (DependencyStatus::Internal === $edge->status && $from !== $to) {
                $targets[$from][$to] = ($targets[$from][$to] ?? 0) + 1;
            }
        }

        return new ReferenceGraph($targets);
    }

    /** @param non-empty-list<Symbol> $symbols */
    private function metrics(string $name, array $symbols, int $incoming, int $outgoing): NamespaceMetrics
    {
        $classLike = array_filter($symbols, static fn(Symbol $symbol): bool => \in_array($symbol->kind, [SymbolKind::Class_, SymbolKind::Interface], true));
        $abstract = array_filter($classLike, static fn(Symbol $symbol): bool => $symbol->isAbstract());

        return new NamespaceMetrics($name, \count($symbols), \count($classLike), \count($abstract), $incoming, $outgoing);
    }

    private function namespaceOf(string $name): string
    {
        $separator = strrpos($name, '\\');

        return false === $separator ? '' : substr($name, 0, $separator);
    }
}
