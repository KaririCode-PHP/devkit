<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\ReferenceGraph;

/**
 * Finds the cycles in the graphs of declarations, namespaces and components: the groups of names that reach each other,
 * and a name that refers to itself. They are the strongly connected components of the graph.
 *
 * @internal
 */
final class DocumentationDependencyCycles
{
    /**
     * The groups of names that refer to each other, each in name order. The graph holds the names in lower case.
     *
     * @param list<string> $names
     * @return list<list<string>>
     */
    public function find(array $names, ReferenceGraph $graph): array
    {
        $labels = [];
        foreach ($names as $name) {
            $labels[strtolower($name)] = $name;
        }

        $visited = [];
        $order = [];
        foreach (array_keys($labels) as $key) {
            $this->finish($key, $graph->targets, $visited, $order);
        }

        $visited = [];
        $cycles = [];
        foreach (array_reverse($order) as $key) {
            if (isset($visited[$key])) {
                continue;
            }
            $component = [];
            $this->finish($key, $graph->sources, $visited, $component);
            if (\count($component) < 2 && ! isset($graph->targets[$key][$key])) {
                continue;
            }
            sort($component, SORT_STRING);
            $cycles[] = array_map(static fn(string $member): string => $labels[strtolower($member)], $component);
        }
        usort(
            $cycles,
            /**
             * @param list<string> $left
             * @param list<string> $right
             */
            static fn(array $left, array $right): int => strcmp($left[0], $right[0]),
        );

        return $cycles;
    }

    /**
     * @param array<string, array<string, int>> $edges
     * @param array<string, true> $visited
     * @param list<string> $order
     */
    private function finish(string $key, array $edges, array &$visited, array &$order): void
    {
        if (isset($visited[$key])) {
            return;
        }
        $visited[$key] = true;
        foreach (array_keys($edges[$key] ?? []) as $target) {
            $this->finish($target, $edges, $visited, $order);
        }
        $order[] = $key;
    }
}
