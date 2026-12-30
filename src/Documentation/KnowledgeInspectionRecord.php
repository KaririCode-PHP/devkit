<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the inspection of a knowledge export as the document of `docs:export:verify`.
 *
 * @internal
 */
final class KnowledgeInspectionRecord
{
    /** @return array<string, mixed> */
    public static function fields(KnowledgeInspection $inspection): array
    {
        return [
            'package' => $inspection->package?->name,
            'revision' => $inspection->statedRevision,
            'tag' => $inspection->tag?->name,
            'passed' => $inspection->passed,
            'publicationEligible' => $inspection->publicationEligible,
            'symbols' => array_map(SymbolIdentityRecord::fields(...), $inspection->symbols),
            'references' => array_map(ReferenceRecord::fields(...), $inspection->references),
            'issues' => $inspection->issues,
        ];
    }
}
