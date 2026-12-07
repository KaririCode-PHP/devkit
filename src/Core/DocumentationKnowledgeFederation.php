<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/** Join admitted component exports without guessing ownership from prefixes. */
final class DocumentationKnowledgeFederation
{
    /** @param list<string> $artifacts
     *  @return array<string, mixed>
     */
    public function build(array $artifacts, bool $publication = false): array
    {
        $components = [];
        $owners = [];
        $references = [];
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
            if (isset($components[$package])) {
                $issues[] = 'Duplicate component: ' . $package;

                continue;
            }

            $components[$package] = ['package' => $package, 'revision' => $report['revision'], 'tag' => $report['tag'], 'sha256' => hash('sha256', $bytes)];
            foreach ($report['symbols'] as $symbol) {
                $owners[strtolower($symbol['name'])][] = ['package' => $package, ...$symbol];
            }
            foreach ($report['references'] as $reference) {
                $references[] = ['package' => $package, ...$reference];
            }
        }
        ksort($components, SORT_STRING);
        ksort($owners, SORT_STRING);
        $index = [];
        foreach ($owners as $matches) {
            array_push($index, ...$matches);
        }

        $dependencies = [];
        $adjacency = [];
        $incoming = [];
        $counts = [];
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
            $dependencies[] = ['reference' => $reference, 'target' => $target, 'status' => $status];
            if (null !== $target && $target['package'] !== $reference['package']) {
                $from = $reference['package'];
                $to = $target['package'];
                $adjacency[$from][$to] = true;
                $incoming[$to][$from] = true;
                $counts[$from][$to] = ($counts[$from][$to] ?? 0) + 1;
            }
        }

        $nodes = [];
        $edges = [];
        foreach (array_keys($components) as $package) {
            $nodes[] = ['package' => $package, 'incoming' => \count($incoming[$package] ?? []), 'outgoing' => \count($adjacency[$package] ?? [])];
            $targets = $counts[$package] ?? [];
            ksort($targets, SORT_STRING);
            foreach ($targets as $target => $count) {
                $edges[] = ['from' => $package, 'to' => $target, 'references' => $count];
            }
        }

        return [
            'schemaVersion' => '1.1',
            'publicationRequired' => $publication,
            'components' => array_values($components),
            'symbols' => $index,
            'dependencies' => $dependencies,
            'componentGraph' => ['nodes' => $nodes, 'edges' => $edges, 'cycles' => new DocumentationDependencyCycles()->find(array_keys($components), $adjacency)],
            'passed' => [] === $issues && [] !== $components,
            'issues' => $issues,
        ];
    }
}
