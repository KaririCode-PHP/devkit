<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes a route for the catalog of the portal and for the page that it leads to.
 *
 * @internal
 */
final class PortalRouteRecord
{
    /** @return array<string, mixed> */
    public static function fields(PortalRoute $route): array
    {
        return [
            'path' => $route->path,
            'package' => $route->package->name,
            'version' => $route->version,
            'kind' => $route->kind->value,
            'title' => $route->title,
            'source' => $route->source,
            'sha256' => $route->sha256?->digits,
            'line' => $route->line,
            'locale' => $route->locale?->value,
        ];
    }
}
