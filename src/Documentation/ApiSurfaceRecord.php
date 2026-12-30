<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the API surface of one declaration as `docs:extract` lists it.
 *
 * @internal
 */
final class ApiSurfaceRecord
{
    /** @return array<string, mixed> */
    public static function fields(ApiSurface $surface): array
    {
        return [
            'name' => $surface->name,
            'items' => array_map(self::item(...), $surface->items),
            'candidates' => $surface->candidates,
            'documented' => $surface->documented,
            'undocumented' => $surface->candidates - $surface->documented,
        ];
    }

    /** @return array<string, mixed> */
    private static function item(ApiItem $item): array
    {
        return ['kind' => $item->kind->value, 'name' => $item->name, 'line' => $item->line, 'status' => $item->status->value, 'documented' => $item->documented];
    }
}
