<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes an inventory as the document of `docs:discover` and `docs:verify` (schema 1.0).
 *
 * @internal
 */
final class InventoryRecord
{
    /** @return array<string, mixed> */
    public static function fields(Inventory $inventory): array
    {
        return [
            'schemaVersion' => KnowledgeSection::Inventory->version(),
            'package' => ['name' => $inventory->package->name, 'php' => $inventory->package->php],
            'sources' => array_map(self::source(...), $inventory->sources),
            'issues' => $inventory->issues,
        ];
    }

    /** @return array<string, string> */
    private static function source(Source $source): array
    {
        return ['path' => $source->path, 'role' => $source->role->value, 'sha256' => $source->sha256->digits];
    }
}
