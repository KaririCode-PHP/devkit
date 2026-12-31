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
            QualityCheck::Structure->value => InventoryRecord::fields($report->structure),
            QualityCheck::Lint->value => LintRecord::fields($report->lint),
            QualityCheck::References->value => AnchorRecord::fields($report->references),
            QualityCheck::Coverage->value => ApiCoverageRecord::fields($report->coverage),
            QualityCheck::Examples->value => ExampleVerificationRecord::fields($report->examples),
        ];
        if ($report->provenance instanceof ProvenanceReport) {
            $checks[QualityCheck::Provenance->value] = ProvenanceRecord::fields($report->provenance);
        }

        return [
            'schemaVersion' => '1.0',
            'passed' => [] === $report->failed,
            'failed' => array_map(static fn(QualityCheck $check): string => $check->value, $report->failed),
            'checks' => $checks,
        ];
    }
}
