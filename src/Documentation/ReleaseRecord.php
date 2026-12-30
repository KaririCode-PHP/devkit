<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes a release report as the `release` section of a knowledge export (schema 1.0).
 *
 * @internal
 */
final class ReleaseRecord
{
    /** @return array<string, mixed> */
    public static function fields(ReleaseReport $report): array
    {
        return ['schemaVersion' => '1.0', 'tag' => $report->tag->name, 'revision' => $report->revision->digits, 'issues' => $report->issues];
    }
}
