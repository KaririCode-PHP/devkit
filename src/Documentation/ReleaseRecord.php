<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes a release report as the `release` section of a knowledge export.
 *
 * @internal
 */
final class ReleaseRecord
{
    /** @return array<string, mixed> */
    public static function fields(ReleaseReport $report): array
    {
        return ['schemaVersion' => KnowledgeSection::Release->version(), 'tag' => $report->tag->name, 'revision' => $report->revision->digits, 'issues' => $report->issues];
    }
}
