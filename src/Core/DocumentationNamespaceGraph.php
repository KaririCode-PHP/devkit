<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Aggregate inventoried declaration dependencies into exact namespaces.
 *
 * @phpstan-import-type Node from DocumentationArchitecture
 * @phpstan-import-type Edge from DocumentationArchitecture
 * @phpstan-type Group array{name: string, declarations: int, classLike: int, abstract: int, incoming: int, outgoing: int, instability: ?float, abstractness: ?float}
 * @phpstan-type Link array{from: string, to: string, references: int}
 * @phpstan-type Graph array{nodes: list<Group>, edges: list<Link>, cycles: list<list<string>>}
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
        $groups = [];
        $owners = [];
        foreach ($nodes as $node) {
            $name = $this->namespaceOf($node['name']);
            $key = strtolower($name);
            $owners[strtolower($node['name'])] = $key;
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

        $reports = [];
        $links = [];
        foreach ($groups as $key => $group) {
            $in = \count($incoming[$key] ?? []);
            $out = \count($adjacency[$key] ?? []);
            $total = $in + $out;
            $reports[] = [
                ...$group,
                'incoming' => $in,
                'outgoing' => $out,
                'instability' => 0 === $total ? null : round((float) $out / (float) $total, 4),
                'abstractness' => 0 === $group['classLike'] ? null : round((float) $group['abstract'] / (float) $group['classLike'], 4),
            ];
            $targets = $counts[$key] ?? [];
            ksort($targets, SORT_STRING);
            foreach ($targets as $target => $count) {
                $links[] = ['from' => $group['name'], 'to' => $groups[$target]['name'], 'references' => $count];
            }
        }

        return [
            'nodes' => $reports,
            'edges' => $links,
            'cycles' => new DocumentationDependencyCycles()->find(array_column($reports, 'name'), $adjacency),
        ];
    }

    private function namespaceOf(string $name): string
    {
        $separator = strrpos($name, '\\');

        return false === $separator ? '' : substr($name, 0, $separator);
    }
}
