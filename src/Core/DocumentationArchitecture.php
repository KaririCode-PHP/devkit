<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Declaration-level architectural dependencies, not a runtime call graph.
 *
 * @phpstan-import-type Symbol from DocumentationSymbols
 * @phpstan-import-type TypeResolution from DocumentationTypeResolver
 * @phpstan-import-type Graph from DocumentationNamespaceGraph
 * @phpstan-type Edge array{from: string, to: string, relation: string, path: string, line: int, member: ?string, status: string}
 * @phpstan-type Node array{name: string, kind: string, abstract: bool, path: string, line: int, sha256: string, incoming: int, outgoing: int, external: int, ambiguous: int}
 */
final class DocumentationArchitecture
{
    /**
     * @param list<Symbol> $symbols
     * @return array{schemaVersion: string, nodes: list<Node>, edges: list<Edge>, cycles: list<list<string>>, ambiguous: list<string>, namespaces: Graph}
     */
    public function build(array $symbols): array
    {
        $index = [];
        foreach ($symbols as $symbol) {
            $index[strtolower($symbol['name'])][] = $symbol;
        }
        ksort($index, SORT_STRING);

        $edges = [];
        $ambiguous = [];
        foreach ($index as $group) {
            if (1 !== \count($group)) {
                $ambiguous[] = $group[0]['name'];

                continue;
            }
            array_push($edges, ...$this->edges($group[0]));
        }

        $adjacency = [];
        $incoming = [];
        $external = [];
        $uncertain = [];
        foreach ($edges as &$edge) {
            $from = strtolower($edge['from']);
            $to = strtolower($edge['to']);
            $matches = $index[$to] ?? [];
            if ([] === $matches) {
                $edge['status'] = 'outside-inventory';
                $external[$from][$to] = true;
            } elseif (1 !== \count($matches)) {
                $edge['status'] = 'ambiguous';
                $uncertain[$from][$to] = true;
            } else {
                $edge['status'] = 'internal';
                $edge['to'] = $matches[0]['name'];
                $adjacency[$from][$to] = true;
                $incoming[$to][$from] = true;
            }
        }
        unset($edge);

        $nodes = [];
        foreach ($index as $key => $group) {
            if (1 !== \count($group)) {
                continue;
            }
            $symbol = $group[0];
            $nodes[] = [
                'name' => $symbol['name'],
                'kind' => $symbol['kind'],
                'abstract' => 'interface' === $symbol['kind'] || \in_array('abstract', $symbol['modifiers'], true),
                'path' => $symbol['path'],
                'line' => $symbol['line'],
                'sha256' => $symbol['sha256'],
                'incoming' => \count($incoming[$key] ?? []),
                'outgoing' => \count($adjacency[$key] ?? []),
                'external' => \count($external[$key] ?? []),
                'ambiguous' => \count($uncertain[$key] ?? []),
            ];
        }

        $cycles = new DocumentationDependencyCycles()->find(array_column($nodes, 'name'), $adjacency);

        return ['schemaVersion' => '1.1', 'nodes' => $nodes, 'edges' => $edges, 'cycles' => $cycles, 'ambiguous' => $ambiguous, 'namespaces' => new DocumentationNamespaceGraph()->build($nodes, $edges)];
    }

    /**
     * @param Symbol $symbol
     * @return list<Edge>
     */
    private function edges(array $symbol): array
    {
        $edges = [];
        $relationships = $symbol['resolvedRelationships'];
        foreach (['extends', 'implements'] as $relation) {
            foreach ($relationships[$relation] as $target) {
                $edges[] = $this->edge($symbol, $target, $relation, $symbol['line'], null);
            }
        }
        foreach ($relationships['traitUses'] as $position => $group) {
            foreach ($group as $target) {
                $edges[] = $this->edge($symbol, $target, 'trait-use', $symbol['relationships']['traitUses'][$position]['line'] ?? $symbol['line'], null);
            }
        }
        foreach ($symbol['methods'] as $position => $method) {
            $types = $symbol['typeResolutions']['methods'][$position];
            array_push($edges, ...$this->typeEdges($symbol, $types['returnType'], 'return-type', $method['line'], $method['name']));
            foreach ($method['parameterDetails'] as $parameterPosition => $parameter) {
                array_push($edges, ...$this->typeEdges($symbol, $types['parameters'][$parameterPosition], 'parameter-type', $parameter['line'], $method['name'] . ':$' . $parameter['name']));
            }
        }
        foreach ($symbol['members'] as $position => $member) {
            array_push($edges, ...$this->typeEdges($symbol, $symbol['typeResolutions']['members'][$position], $member['kind'] . '-type', $member['line'], $member['name']));
        }

        return $edges;
    }

    /**
     * @param Symbol $symbol
     * @param TypeResolution|null $resolution
     * @return list<Edge>
     */
    private function typeEdges(array $symbol, ?array $resolution, string $relation, int $line, string $member): array
    {
        $edges = [];
        foreach ($resolution['atoms'] ?? [] as $atom) {
            if ('builtin' === $atom['kind'] || null === $atom['target'] || 0 === strcasecmp($symbol['name'], $atom['target'])) {
                continue;
            }
            $edges[] = $this->edge($symbol, $atom['target'], $relation, $line, $member);
        }

        return $edges;
    }

    /**
     * @param Symbol $symbol
     * @return Edge
     */
    private function edge(array $symbol, string $target, string $relation, int $line, ?string $member): array
    {
        return [
            'from' => $symbol['name'],
            'to' => $target,
            'relation' => $relation,
            'path' => $symbol['path'],
            'line' => $line,
            'member' => $member,
            'status' => 'unclassified',
        ];
    }
}
