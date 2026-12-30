<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes an anchor report as the document of `docs:references` (schema 1.0).
 *
 * @internal
 */
final class AnchorRecord
{
    /** @return array<string, mixed> */
    public static function fields(AnchorReport $report): array
    {
        return ['schemaVersion' => KnowledgeSection::References->version(), 'checked' => $report->checked, 'skipped' => $report->skipped, 'issues' => $report->issues];
    }
}
