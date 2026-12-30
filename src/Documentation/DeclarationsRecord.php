<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the declarations of a project as the document of `docs:extract` (schema 1.11).
 *
 * @internal
 */
final class DeclarationsRecord
{
    /** @return array<string, mixed> */
    public static function fields(Declarations $declarations): array
    {
        return [
            'schemaVersion' => KnowledgeSection::Declarations->version(),
            'symbols' => array_map(SymbolRecord::fields(...), $declarations->symbols),
            'hierarchies' => array_map(HierarchyRecord::fields(...), $declarations->hierarchies),
            'methodCompositions' => array_map(MethodCompositionRecord::fields(...), $declarations->methodCompositions),
            'memberCompositions' => array_map(MemberCompositionRecord::fields(...), $declarations->memberCompositions),
            'apiSurfaces' => array_map(ApiSurfaceRecord::fields(...), $declarations->apiSurfaces),
        ];
    }
}
