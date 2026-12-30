<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the documentation checks as the document of `docs:quality` (schema 1.0). The provenance is there
 * only when it was asked for.
 *
 * @internal
 */
final class QualityReportRecord
{
    /** @return array<string, mixed> */
    public static function fields(QualityReport $report): array
    {
        $checks = [
            'structure' => InventoryRecord::fields($report->structure),
            'lint' => LintRecord::fields($report->lint),
            'references' => AnchorRecord::fields($report->references),
            'coverage' => ApiCoverageRecord::fields($report->coverage),
            'examples' => ExampleVerificationRecord::fields($report->examples),
        ];
        if ($report->provenance instanceof ProvenanceReport) {
            $checks['provenance'] = ProvenanceRecord::fields($report->provenance);
        }

        return ['schemaVersion' => '1.0', 'passed' => [] === $report->failed, 'failed' => $report->failed, 'checks' => $checks];
    }
}
