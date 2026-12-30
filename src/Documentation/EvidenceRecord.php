<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the check of the evidence files as the document of `docs:evidence:verify` (schema 1.0).
 *
 * @internal
 */
final class EvidenceRecord
{
    /** @return array<string, mixed> */
    public static function fields(EvidenceReport $report): array
    {
        return [
            'schemaVersion' => '1.0',
            'configured' => null !== $report->manifestSha256,
            'manifestSha256' => $report->manifestSha256,
            'checked' => $report->checked,
            'issues' => $report->issues,
        ];
    }
}
