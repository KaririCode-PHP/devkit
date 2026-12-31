<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the docblock coverage of the API as the document of `docs:coverage` (schema 1.0).
 *
 * @internal
 */
final class ApiCoverageRecord
{
    /** @return array<string, mixed> */
    public static function fields(ApiCoverage $coverage): array
    {
        return [
            'schemaVersion' => '1.0',
            'candidates' => $coverage->candidates,
            'documented' => $coverage->documented,
            'undocumented' => $coverage->candidates - $coverage->documented,
            'percentage' => $coverage->percentage?->value,
            'minimum' => $coverage->minimum?->percent,
            'missing' => array_map(self::missing(...), $coverage->missing),
            'issues' => $coverage->issues,
        ];
    }

    /** @return array<string, mixed> */
    private static function missing(MissingPhpDoc $missing): array
    {
        return ['owner' => $missing->owner, 'kind' => $missing->item->kind->value, 'name' => $missing->item->name, 'line' => $missing->item->line];
    }
}
