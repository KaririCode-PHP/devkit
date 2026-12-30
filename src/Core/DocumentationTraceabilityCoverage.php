<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Measure explicit implementation and verification links, not compliance.
 *
 * @internal
 *
 * @phpstan-import-type Endpoint from DocumentationTraceability
 * @phpstan-import-type Link from DocumentationTraceability
 * @phpstan-type Row array{target: Endpoint, implemented: bool, verified: bool}
 */
final class DocumentationTraceabilityCoverage
{
    /**
     * @param list<Endpoint> $sources
     * @param list<Endpoint> $contracts
     * @param list<Link> $links
     * @return array{schemaVersion: string, targets: list<Row>, total: int, implemented: int, verified: int, linked: int, percentage: ?float, issues: list<string>}
     */
    public function build(array $sources, array $contracts, array $links, bool $strict = false): array
    {
        $rows = [];
        foreach ($this->targets($sources, $contracts) as $target) {
            $rows[] = ['target' => $target, 'implemented' => $this->implemented($target, $links), 'verified' => $this->verified($target, $links)];
        }
        $total = \count($rows);
        $linked = \count(array_filter($rows, static fn(array $row): bool => $row['implemented'] && $row['verified']));

        return [
            'schemaVersion' => '1.0',
            'targets' => $rows,
            'total' => $total,
            'implemented' => \count(array_filter(array_column($rows, 'implemented'))),
            'verified' => \count(array_filter(array_column($rows, 'verified'))),
            'linked' => $linked,
            'percentage' => 0 === $total ? null : round(100.0 * (float) $linked / (float) $total, 2),
            'issues' => $strict ? $this->issues($rows) : [],
        ];
    }

    /**
     * The specifications among the sources, then the contracts.
     *
     * @param list<Endpoint> $sources
     * @param list<Endpoint> $contracts
     * @return list<Endpoint>
     */
    private function targets(array $sources, array $contracts): array
    {
        $targets = [];
        foreach ($sources as $source) {
            if ('specification' === $source['role']) {
                $targets[] = $source;
            }
        }

        return [...$targets, ...$contracts];
    }

    /**
     * Whether an implementation file or a class is linked as implementing the target.
     *
     * @param Endpoint $target
     * @param list<Link> $links
     */
    private function implemented(array $target, array $links): bool
    {
        return array_any($links, fn(array $link): bool => $link['to'] === $target && 'implements' === $link['relation'] && $this->implementation($link['from']));
    }

    /**
     * Whether an endpoint is an implementation file or a class.
     *
     * @param Endpoint $origin
     */
    private function implementation(array $origin): bool
    {
        return 'implementation' === $origin['role'] || ('symbol' === $origin['kind'] && 'class' === $origin['role']);
    }

    /**
     * Whether a test is linked as verifying the target.
     *
     * @param Endpoint $target
     * @param list<Link> $links
     */
    private function verified(array $target, array $links): bool
    {
        return array_any($links, static fn(array $link): bool => $link['to'] === $target && 'verifies' === $link['relation'] && 'test' === $link['from']['role']);
    }

    /**
     * An issue for each target that is not both implemented and verified, or for an
     * empty scope.
     *
     * @param list<Row> $rows
     * @return list<string>
     */
    private function issues(array $rows): array
    {
        $issues = [];
        foreach ($rows as $row) {
            if (! $row['implemented'] || ! $row['verified']) {
                $issues[] = 'Missing explicit implementation or verification link: ' . $row['target']['id'];
            }
        }
        if ([] === $rows) {
            $issues[] = 'No specification or contract targets in scope.';
        }

        return $issues;
    }
}
