<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\Sha256;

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
            'configured' => $report->manifestSha256 instanceof Sha256,
            'manifestSha256' => $report->manifestSha256?->digits,
            'checked' => $report->checked,
            'issues' => $report->issues,
        ];
    }
}
