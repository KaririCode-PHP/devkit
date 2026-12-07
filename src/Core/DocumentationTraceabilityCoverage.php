<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Measure explicit implementation and verification links, not compliance.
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
        $targets = [];
        foreach ($sources as $source) {
            if ('specification' === $source['role']) {
                $targets[] = $source;
            }
        }
        array_push($targets, ...$contracts);

        $rows = [];
        $implemented = 0;
        $verified = 0;
        $linked = 0;
        $issues = [];
        foreach ($targets as $target) {
            $hasImplementation = false;
            $hasVerification = false;
            foreach ($links as $link) {
                if ($link['to'] !== $target) {
                    continue;
                }
                $origin = $link['from'];
                if ('implements' === $link['relation'] && ('implementation' === $origin['role'] || ('symbol' === $origin['kind'] && 'class' === $origin['role']))) {
                    $hasImplementation = true;
                }
                if ('verifies' === $link['relation'] && 'test' === $origin['role']) {
                    $hasVerification = true;
                }
            }
            $implemented += (int) $hasImplementation;
            $verified += (int) $hasVerification;
            $linked += (int) ($hasImplementation && $hasVerification);
            $rows[] = ['target' => $target, 'implemented' => $hasImplementation, 'verified' => $hasVerification];
            if ($strict && (! $hasImplementation || ! $hasVerification)) {
                $issues[] = 'Missing explicit implementation or verification link: ' . $target['id'];
            }
        }
        $total = \count($rows);
        if ($strict && 0 === $total) {
            $issues[] = 'No specification or contract targets in scope.';
        }

        return [
            'schemaVersion' => '1.0',
            'targets' => $rows,
            'total' => $total,
            'implemented' => $implemented,
            'verified' => $verified,
            'linked' => $linked,
            'percentage' => 0 === $total ? null : round(100.0 * (float) $linked / (float) $total, 2),
            'issues' => $issues,
        ];
    }
}
