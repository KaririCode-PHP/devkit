<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Strongly connected components of the internal declaration graph.
 *
 * @internal
 */
final class DocumentationDependencyCycles
{
    /**
     * @param list<string> $names
     * @param array<string, array<string, true>> $edges
     * @return list<list<string>>
     */
    public function find(array $names, array $edges): array
    {
        $labels = [];
        foreach ($names as $name) {
            $labels[strtolower($name)] = $name;
        }
        $reverse = [];
        foreach ($edges as $from => $targets) {
            foreach ($targets as $to => $present) {
                $reverse[$to][$from] = $present;
            }
        }

        $visited = [];
        $order = [];
        foreach (array_keys($labels) as $key) {
            $this->finish($key, $edges, $visited, $order);
        }

        $visited = [];
        $cycles = [];
        foreach (array_reverse($order) as $key) {
            if (isset($visited[$key])) {
                continue;
            }
            $component = [];
            $this->finish($key, $reverse, $visited, $component);
            if (\count($component) < 2 && ! isset($edges[$key][$key])) {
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
     * @param array<string, array<string, true>> $edges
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
