<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Aggregate inventoried declaration dependencies into exact namespaces.
 *
 * @internal
 *
 * @phpstan-import-type Node from DocumentationArchitecture
 * @phpstan-import-type Edge from DocumentationArchitecture
 * @phpstan-type Group array{name: string, declarations: int, classLike: int, abstract: int, incoming: int, outgoing: int, instability: ?float, abstractness: ?float, distance: ?float}
 * @phpstan-type Link array{from: string, to: string, references: int}
 * @phpstan-type Graph array{nodes: list<Group>, edges: list<Link>, cycles: list<list<string>>}
 * @phpstan-type Declarations array{name: string, declarations: int, classLike: int, abstract: int}
 * @phpstan-type References array{adjacency: array<string, array<string, true>>, incoming: array<string, array<string, true>>, counts: array<string, array<string, int>>}
 */
final class DocumentationNamespaceGraph
{
    /**
     * @param list<Node> $nodes
     * @param list<Edge> $edges
     * @return Graph
     */
    public function build(array $nodes, array $edges): array
    {
        $groups = $this->groups($nodes);
        $references = $this->references($edges, $this->owners($nodes));
        $reports = [];
        $links = [];
        foreach ($groups as $key => $group) {
            $reports[] = $this->report($group, \count($references['incoming'][$key] ?? []), \count($references['adjacency'][$key] ?? []));
            $targets = $references['counts'][$key] ?? [];
            ksort($targets, SORT_STRING);
            foreach ($targets as $target => $count) {
                $links[] = ['from' => $group['name'], 'to' => $groups[$target]['name'], 'references' => $count];
            }
        }

        return [
            'nodes' => $reports,
            'edges' => $links,
            'cycles' => new DocumentationDependencyCycles()->find(array_column($reports, 'name'), $references['adjacency']),
        ];
    }

    /**
     * Count the declarations of each namespace, keyed by lower-case name, in name order. The first
     * declaration of a namespace gives it its name.
     *
     * @param list<Node> $nodes
     * @return array<string, Declarations>
     */
    private function groups(array $nodes): array
    {
        $groups = [];
        foreach ($nodes as $node) {
            $name = $this->namespaceOf($node['name']);
            $key = strtolower($name);
            $groups[$key] ??= ['name' => $name, 'declarations' => 0, 'classLike' => 0, 'abstract' => 0];
            ++$groups[$key]['declarations'];
            if (\in_array($node['kind'], ['class', 'interface'], true)) {
                ++$groups[$key]['classLike'];
                if ($node['abstract']) {
                    ++$groups[$key]['abstract'];
                }
            }
        }
        ksort($groups, SORT_STRING);

        return $groups;
    }

    /**
     * Map each declaration to its namespace, both in lower case.
     *
     * @param list<Node> $nodes
     * @return array<string, string>
     */
    private function owners(array $nodes): array
    {
        $owners = [];
        foreach ($nodes as $node) {
            $owners[strtolower($node['name'])] = strtolower($this->namespaceOf($node['name']));
        }

        return $owners;
    }

    /**
     * Count the internal references from one namespace to another; the maps hold each pair once.
     *
     * @param list<Edge> $edges
     * @param array<string, string> $owners
     * @return References
     */
    private function references(array $edges, array $owners): array
    {
        $adjacency = [];
        $incoming = [];
        $counts = [];
        foreach ($edges as $edge) {
            if ('internal' !== $edge['status']) {
                continue;
            }
            $from = $owners[strtolower($edge['from'])];
            $to = $owners[strtolower($edge['to'])];
            if ($from === $to) {
                continue;
            }
            $adjacency[$from][$to] = true;
            $incoming[$to][$from] = true;
            $counts[$from][$to] = ($counts[$from][$to] ?? 0) + 1;
        }

        return ['adjacency' => $adjacency, 'incoming' => $incoming, 'counts' => $counts];
    }

    /**
     * Report a namespace with its coupling and metrics, rounded to four places; a metric is null when
     * the namespace has nothing to measure it by.
     *
     * @param Declarations $group
     * @return Group
     */
    private function report(array $group, int $in, int $out): array
    {
        $total = $in + $out;
        $instability = 0 === $total ? null : (float) $out / (float) $total;
        $abstractness = 0 === $group['classLike'] ? null : (float) $group['abstract'] / (float) $group['classLike'];

        return [
            ...$group,
            'incoming' => $in,
            'outgoing' => $out,
            'instability' => null === $instability ? null : round($instability, 4),
            'abstractness' => null === $abstractness ? null : round($abstractness, 4),
            'distance' => null === $instability || null === $abstractness ? null : round(abs($instability + $abstractness - 1.0), 4),
        ];
    }

    private function namespaceOf(string $name): string
    {
        $separator = strrpos($name, '\\');

        return false === $separator ? '' : substr($name, 0, $separator);
    }
}
