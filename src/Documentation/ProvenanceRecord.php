<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes a provenance report as the document of `docs:provenance` (schema 1.0).
 *
 * @internal
 */
final class ProvenanceRecord
{
    /** @return array<string, mixed> */
    public static function fields(ProvenanceReport $report): array
    {
        return [
            'schemaVersion' => KnowledgeSection::Provenance->version(),
            'revision' => $report->head->revision->digits,
            'objectFormat' => $report->head->format->value,
            'checked' => $report->checked,
            'issues' => $report->issues,
        ];
    }
}
