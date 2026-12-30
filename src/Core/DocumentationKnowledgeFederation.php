<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\ReferenceGraph;

/**
 * Join admitted component exports without guessing ownership from prefixes.
 *
 * @internal
 *
 * @phpstan-import-type SymbolIdentity from DocumentationKnowledgeIntegrity
 * @phpstan-import-type Reference from DocumentationKnowledgeIntegrity
 * @phpstan-type Component array{package: string, revision: ?string, tag: ?string, sha256: string}
 * @phpstan-type Admitted array{component: Component, symbols: list<SymbolIdentity>, references: list<Reference>}
 * @phpstan-type Owner array{package: string, name: string, path: string, sha256: string, line: int}
 * @phpstan-type Located array{package: string, from: string, to: string, relation: string, status: string, path: string, line: int}
 * @phpstan-type Dependencies array{dependencies: list<array{reference: Located, target: ?Owner, status: string}>, adjacency: array<string, array<string, true>>, incoming: array<string, array<string, true>>, counts: array<string, array<string, int>>}
 */
final class DocumentationKnowledgeFederation
{
    /** @param list<string> $artifacts
     *  @return array<string, mixed>
     */
    public function build(array $artifacts, bool $publication = false): array
    {
        $admission = $this->admit($artifacts, $publication);
        $owners = $this->owners($admission['admitted']);
        $graph = $this->dependencies($this->references($admission['admitted']), $owners);
        $components = array_map(static fn(array $export): array => $export['component'], $admission['admitted']);
        ksort($components, SORT_STRING);
        $index = [];
        foreach ($owners as $matches) {
            array_push($index, ...$matches);
        }

        return [
            'schemaVersion' => '1.1',
            'publicationRequired' => $publication,
            'components' => array_values($components),
            'symbols' => $index,
            'dependencies' => $graph['dependencies'],
            'componentGraph' => $this->componentGraph(array_keys($components), $graph),
            'passed' => [] === $admission['issues'] && [] !== $components,
            'issues' => $admission['issues'],
        ];
    }

    /**
     * Inspect each artifact and keep the first export of each package, in the order given.
     * A refused or duplicate artifact adds its issues instead.
     *
     * @param list<string> $artifacts
     * @return array{admitted: array<string, Admitted>, issues: list<string>}
     */
    private function admit(array $artifacts, bool $publication): array
    {
        $admitted = [];
        $issues = [];
        $inspector = new DocumentationKnowledgeIntegrity();
        foreach ($artifacts as $position => $bytes) {
            $report = $inspector->inspect($bytes);
            $package = $report['package'];
            if (! $report['passed'] || null === $package || ($publication && ! $report['publicationEligible'])) {
                $issues[] = 'Artifact ' . ($position + 1) . ': not admitted.';
                array_push($issues, ...$report['issues']);

                continue;
            }
            if (isset($admitted[$package])) {
                $issues[] = 'Duplicate component: ' . $package;

                continue;
            }

            $admitted[$package] = [
                'component' => ['package' => $package, 'revision' => $report['revision'], 'tag' => $report['tag'], 'sha256' => hash('sha256', $bytes)],
                'symbols' => $report['symbols'],
                'references' => $report['references'],
            ];
        }

        return ['admitted' => $admitted, 'issues' => $issues];
    }

    /**
     * The admitted symbols by lowercase name, names in byte order, the owners of one
     * name in the order they were admitted.
     *
     * @param array<string, Admitted> $admitted
     * @return array<string, non-empty-list<Owner>>
     */
    private function owners(array $admitted): array
    {
        $owners = [];
        foreach ($admitted as $export) {
            foreach ($export['symbols'] as $symbol) {
                $owners[strtolower($symbol['name'])][] = ['package' => $export['component']['package'], ...$symbol];
            }
        }
        ksort($owners, SORT_STRING);

        return $owners;
    }

    /**
     * The references of the admitted exports, each with the package that makes it.
     *
     * @param array<string, Admitted> $admitted
     * @return list<Located>
     */
    private function references(array $admitted): array
    {
        $references = [];
        foreach ($admitted as $export) {
            foreach ($export['references'] as $reference) {
                $references[] = ['package' => $export['component']['package'], ...$reference];
            }
        }

        return $references;
    }

    /**
     * Resolve each reference that leaves its own inventory against the admitted owners,
     * and count the references from one component to another.
     *
     * @param list<Located> $references
     * @param array<string, non-empty-list<Owner>> $owners
     * @return Dependencies
     */
    private function dependencies(array $references, array $owners): array
    {
        $graph = ['dependencies' => [], 'adjacency' => [], 'incoming' => [], 'counts' => []];
        foreach ($references as $reference) {
            if ('outside-inventory' !== $reference['status']) {
                continue;
            }
            $targets = $owners[strtolower($reference['to'])] ?? [];
            $target = 1 === \count($targets) ? $targets[0] : null;
            $status = match (true) {
                [] === $targets => 'unresolved',
                null === $target => 'ambiguous',
                $target['package'] === $reference['package'] => 'same-component',
                default => 'cross-component',
            };
            $graph['dependencies'][] = ['reference' => $reference, 'target' => $target, 'status' => $status];
            if (null !== $target && $target['package'] !== $reference['package']) {
                $from = $reference['package'];
                $to = $target['package'];
                $graph['adjacency'][$from][$to] = true;
                $graph['incoming'][$to][$from] = true;
                $graph['counts'][$from][$to] = ($graph['counts'][$from][$to] ?? 0) + 1;
            }
        }

        return $graph;
    }

    /**
     * The nodes, edges and cycles between the given components.
     *
     * @param list<string> $packages
     * @param Dependencies $graph
     * @return array{nodes: list<array{package: string, incoming: int, outgoing: int}>, edges: list<array{from: string, to: string, references: int}>, cycles: list<list<string>>}
     */
    private function componentGraph(array $packages, array $graph): array
    {
        $nodes = [];
        $edges = [];
        foreach ($packages as $package) {
            $nodes[] = ['package' => $package, 'incoming' => \count($graph['incoming'][$package] ?? []), 'outgoing' => \count($graph['adjacency'][$package] ?? [])];
            $targets = $graph['counts'][$package] ?? [];
            ksort($targets, SORT_STRING);
            foreach ($targets as $target => $count) {
                $edges[] = ['from' => $package, 'to' => $target, 'references' => $count];
            }
        }

        return ['nodes' => $nodes, 'edges' => $edges, 'cycles' => new DocumentationDependencyCycles()->find($packages, new ReferenceGraph($graph['counts']))];
    }
}
