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
        }

        return [
            'schemaVersion' => '1.0',
            'publicationRequired' => $publication,
            'components' => array_values($components),
            'symbols' => $index,
            'dependencies' => $dependencies,
            'passed' => [] === $issues && [] !== $components,
            'issues' => $issues,
        ];
    }
}
