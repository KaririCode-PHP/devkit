<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\Symbol;
use KaririCode\Devkit\Documentation\TypeAtomKind;
use KaririCode\Devkit\Documentation\TypeResolution;

/**
 * Declaration-level architectural dependencies, not a runtime call graph.
 *
 * @internal
 *
 * @phpstan-import-type Graph from DocumentationNamespaceGraph
 * @phpstan-type Edge array{from: string, to: string, relation: string, path: string, line: int, member: ?string, status: string}
 * @phpstan-type Node array{name: string, kind: string, abstract: bool, path: string, line: int, sha256: string, incoming: int, outgoing: int, external: int, ambiguous: int}
 * @phpstan-type Links array{edges: list<Edge>, adjacency: array<string, array<string, true>>, incoming: array<string, array<string, true>>, external: array<string, array<string, true>>, uncertain: array<string, array<string, true>>}
 */
final class DocumentationArchitecture
{
    /**
     * @param list<Symbol> $symbols
     * @return array{schemaVersion: string, nodes: list<Node>, edges: list<Edge>, cycles: list<list<string>>, ambiguous: list<string>, namespaces: Graph}
     */
    public function build(array $symbols): array
    {
        $index = $this->index($symbols);
        $edges = [];
        $ambiguous = [];
        foreach ($index as $group) {
            if (1 !== \count($group)) {
                $ambiguous[] = $group[0]->name;

                continue;
            }
            array_push($edges, ...$this->edges($group[0]));
        }

        $links = $this->link($edges, $index);
        $nodes = $this->nodes($index, $links);
        $cycles = new DocumentationDependencyCycles()->find(array_column($nodes, 'name'), $links['adjacency']);

        return ['schemaVersion' => '1.1', 'nodes' => $nodes, 'edges' => $links['edges'], 'cycles' => $cycles, 'ambiguous' => $ambiguous, 'namespaces' => new DocumentationNamespaceGraph()->build($nodes, $links['edges'])];
    }

    /**
     * Group the declarations by their case-insensitive name, in name order.
     *
     * @param list<Symbol> $symbols
     * @return array<string, non-empty-list<Symbol>>
     */
    private function index(array $symbols): array
    {
        $index = [];
        foreach ($symbols as $symbol) {
            $index[strtolower($symbol->name)][] = $symbol;
        }
        ksort($index, SORT_STRING);

        return $index;
    }

    /**
     * Classify the target of each edge: outside the inventory, ambiguous, or internal under its declared name.
     * The coupling maps hold each distinct pair once, keyed by lower-case name.
     *
     * @param list<Edge> $edges
     * @param array<string, non-empty-list<Symbol>> $index
     * @return Links
     */
    private function link(array $edges, array $index): array
    {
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
                $edge['to'] = $matches[0]->name;
                $adjacency[$from][$to] = true;
                $incoming[$to][$from] = true;
            }
        }
        unset($edge);

        return ['edges' => $edges, 'adjacency' => $adjacency, 'incoming' => $incoming, 'external' => $external, 'uncertain' => $uncertain];
    }

    /**
     * Describe each declaration whose name is unique, with its coupling.
     *
     * @param array<string, non-empty-list<Symbol>> $index
     * @param Links $links
     * @return list<Node>
     */
    private function nodes(array $index, array $links): array
    {
        $nodes = [];
        foreach ($index as $key => $group) {
            if (1 !== \count($group)) {
                continue;
            }
            $symbol = $group[0];
            $nodes[] = [
                'name' => $symbol->name,
                'kind' => $symbol->kind->value,
                'abstract' => $symbol->isAbstract(),
                'path' => $symbol->source->path,
                'line' => $symbol->line,
                'sha256' => $symbol->source->sha256,
                'incoming' => \count($links['incoming'][$key] ?? []),
                'outgoing' => \count($links['adjacency'][$key] ?? []),
                'external' => \count($links['external'][$key] ?? []),
                'ambiguous' => \count($links['uncertain'][$key] ?? []),
            ];
        }

        return $nodes;
    }

    /** @return list<Edge> */
    private function edges(Symbol $symbol): array
    {
        $edges = [];
        foreach ($symbol->resolved->extends as $target) {
            $edges[] = $this->edge($symbol, $target, new DocumentationDependencySite('extends', $symbol->line));
        }
        foreach ($symbol->resolved->implements as $target) {
            $edges[] = $this->edge($symbol, $target, new DocumentationDependencySite('implements', $symbol->line));
        }
        foreach ($symbol->resolved->traitUses as $use) {
            foreach ($use->names as $target) {
                $edges[] = $this->edge($symbol, $target, new DocumentationDependencySite('trait-use', $use->line));
            }
        }
        foreach ($symbol->methods as $position => $method) {
            $types = $symbol->types->methods[$position];
            array_push($edges, ...$this->typeEdges($symbol, $types->return, new DocumentationDependencySite('return-type', $method->line, $method->name)));
            foreach ($method->parameters as $parameterPosition => $parameter) {
                $site = new DocumentationDependencySite('parameter-type', $parameter->line, $method->name . ':$' . $parameter->name);
                array_push($edges, ...$this->typeEdges($symbol, $types->parameters[$parameterPosition], $site));
            }
        }
        foreach ($symbol->members as $position => $member) {
            $site = new DocumentationDependencySite($member->kind->value . '-type', $member->line, $member->name);
            array_push($edges, ...$this->typeEdges($symbol, $symbol->types->members[$position], $site));
        }

        return $edges;
    }

    /** @return list<Edge> */
    private function typeEdges(Symbol $symbol, ?TypeResolution $type, DocumentationDependencySite $site): array
    {
        $edges = [];
        foreach ($type->atoms ?? [] as $atom) {
            if (TypeAtomKind::Builtin === $atom->kind || null === $atom->target || 0 === strcasecmp($symbol->name, $atom->target)) {
                continue;
            }
            $edges[] = $this->edge($symbol, $atom->target, $site);
        }

        return $edges;
    }

    /** @return Edge */
    private function edge(Symbol $symbol, string $target, DocumentationDependencySite $site): array
    {
        return [
            'from' => $symbol->name,
            'to' => $target,
            'relation' => $site->relation,
            'path' => $symbol->source->path,
            'line' => $site->line,
            'member' => $site->member,
            'status' => 'unclassified',
        ];
    }
}
