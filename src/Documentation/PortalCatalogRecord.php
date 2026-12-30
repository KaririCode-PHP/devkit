<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the catalog of a portal as the document of `docs:portal` (schema 1.0). The search index has an entry
 * for each route, in the same order.
 *
 * @internal
 */
final class PortalCatalogRecord
{
    /** @return array<string, mixed> */
    public static function fields(PortalCatalog $catalog): array
    {
        return [
            'schemaVersion' => '1.0',
            'publicationRequired' => $catalog->publicationRequired,
            'components' => array_map(self::component(...), $catalog->components),
            'routes' => array_map(PortalRouteRecord::fields(...), $catalog->routes),
            'search' => array_map(self::searchEntry(...), $catalog->routes),
            'passed' => $catalog->passed,
            'issues' => $catalog->issues,
        ];
    }

    /** @return array<string, mixed> */
    private static function component(PortalComponent $component): array
    {
        $export = $component->export;

        return [
            'package' => $export->package->name,
            'version' => $component->version,
            'revision' => $export->revision?->digits,
            'tag' => $export->tag?->name,
            'artifactSha256' => $export->sha256->digits,
            'route' => $component->route,
        ];
    }

    /** @return array<string, mixed> */
    private static function searchEntry(PortalRoute $route): array
    {
        return ['path' => $route->path, 'title' => $route->title, 'kind' => $route->kind->value, 'package' => $route->package->name, 'version' => $route->version];
    }
}
