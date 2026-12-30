<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes a lint report as the document of `docs:lint` (schema 1.0).
 *
 * @internal
 */
final class LintRecord
{
    /** @return array<string, mixed> */
    public static function fields(LintReport $report): array
    {
        return ['schemaVersion' => '1.0', 'checked' => $report->checked, 'issues' => $report->issues];
    }
}
