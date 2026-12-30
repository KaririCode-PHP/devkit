<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Reachability over inventoried, namespace-resolved class-like declarations.
 *
 * @internal
 *
 * @phpstan-import-type Resolved from DocumentationNamespaceResolver
 * @phpstan-type Node array{name: string, kind: string, resolvedRelationships: Resolved}
 * @phpstan-type Issue array{from: string, relation: string, target: string, reason: string}
 * @phpstan-type Reachability array{ancestors: list<string>, interfaces: list<string>, traits: list<string>, issues: list<Issue>}
 * @phpstan-type Hierarchy array{name: string, ancestors: list<string>, interfaces: list<string>, traits: list<string>, issues: list<Issue>, complete: bool}
 */
final class DocumentationHierarchy
{
    /**
     * @param list<Node> $nodes
     * @return list<Hierarchy>
     */
    public function build(array $nodes): array
    {
        $index = [];
        foreach ($nodes as $node) {
            $index[strtolower($node['name'])][] = $node;
        }

        $hierarchies = [];
        foreach ($nodes as $node) {
            $key = strtolower($node['name']);
            $state = [];
            $closure = ['ancestors' => [], 'interfaces' => [], 'traits' => [], 'issues' => []];
            if (1 !== \count($index[$key])) {
                $closure['issues'][] = $this->issue($node['name'], 'root', $node['name'], 'ambiguous');
            } else {
                $this->visit($node, $index, $state, $closure);
            }

            $hierarchies[] = ['name' => $node['name'], ...$closure, 'complete' => [] === $closure['issues']];
        }

        return $hierarchies;
    }

    /**
     * @param Node $node
     * @param array<string, list<Node>> $index
     * @param array<string, int> $state
     * @param Reachability $closure
     */
    private function visit(array $node, array $index, array &$state, array &$closure): void
    {
        $key = strtolower($node['name']);
        $state[$key] = 1;
        foreach ($this->edges($node) as $edge) {
            $target = strtolower($edge['target']);
            $matches = $index[$target] ?? [];
            $reason = match (true) {
                [] === $matches => 'outside-inventory',
                1 !== \count($matches) => 'ambiguous',
                $matches[0]['kind'] !== $edge['expected'] => 'kind-mismatch',
                1 === ($state[$target] ?? 0) => 'cycle',
                default => null,
            };
            if (null !== $reason) {
                $closure['issues'][] = $this->issue($node['name'], $edge['relation'], $edge['target'], $reason);

                continue;
            }
            if (2 === ($state[$target] ?? 0)) {
                continue;
            }

            $next = $matches[0];
            match ($edge['expected']) {
                'class' => $closure['ancestors'][] = $next['name'],
                'interface' => $closure['interfaces'][] = $next['name'],
                'trait' => $closure['traits'][] = $next['name'],
            };
            $this->visit($next, $index, $state, $closure);
        }
        $state[$key] = 2;
    }

    /**
     * @param Node $node
     * @return list<array{relation: string, target: string, expected: 'class'|'interface'|'trait'}>
     */
    private function edges(array $node): array
    {
        $edges = [];
        $relationships = $node['resolvedRelationships'];
        foreach ($relationships['extends'] as $target) {
            $edges[] = ['relation' => 'extends', 'target' => $target, 'expected' => 'interface' === $node['kind'] ? 'interface' : 'class'];
        }
        foreach ($relationships['implements'] as $target) {
            $edges[] = ['relation' => 'implements', 'target' => $target, 'expected' => 'interface'];
        }
        foreach ($relationships['traitUses'] as $group) {
            foreach ($group as $target) {
                $edges[] = ['relation' => 'uses', 'target' => $target, 'expected' => 'trait'];
            }
        }

        return $edges;
    }

    /** @return Issue */
    private function issue(string $from, string $relation, string $target, string $reason): array
    {
        return ['from' => $from, 'relation' => $relation, 'target' => $target, 'reason' => $reason];
    }
}
