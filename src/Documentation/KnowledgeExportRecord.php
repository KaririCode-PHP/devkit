<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Encodes a knowledge export as the document of `docs:export` (schema 1.0). Every section is sealed with the
 * digest of its own encoding, by which a consumer finds that it was changed.
 *
 * @internal
 */
final class KnowledgeExportRecord
{
    /** @return array<string, mixed> */
    public static function fields(KnowledgeExport $export): array
    {
        $inventory = InventoryRecord::fields($export->inventory);
        $sections = ['inventory' => $inventory, ...self::sections($export)];

        return [
            'schemaVersion' => '1.0',
            'package' => $inventory['package'],
            'revision' => $export->provenance?->head->revision->digits,
            'provenanceRequested' => $export->provenance instanceof ProvenanceReport,
            'sourceCount' => \count($export->inventory->sources),
            'inventorySha256' => self::digest($inventory)->digits,
            'sectionsSha256' => self::digest($sections)->digits,
            'manifest' => self::manifest($sections),
            'sections' => $sections,
            'passed' => [] === $export->issues,
            'issues' => $export->issues,
        ];
    }

    /** @return array<string, array<string, mixed>> The sections that follow the inventory */
    private static function sections(KnowledgeExport $export): array
    {
        $sections = [
            'declarations' => DeclarationsRecord::fields($export->declarations),
            'architecture' => ArchitectureRecord::fields($export->architecture),
            'traceability' => TraceabilityRecord::fields($export->traceability),
            'examples' => ExampleVerificationRecord::fields($export->examples),
            'lint' => LintRecord::fields($export->lint),
            'references' => AnchorRecord::fields($export->references),
        ];
        if ($export->provenance instanceof ProvenanceReport) {
            $sections['provenance'] = ProvenanceRecord::fields($export->provenance);
        }
        if ($export->release instanceof ReleaseReport) {
            $sections['release'] = ReleaseRecord::fields($export->release);
        }

        return $sections;
    }

    /**
     * @param array<string, array<string, mixed>> $sections
     * @return list<array<string, mixed>>
     */
    private static function manifest(array $sections): array
    {
        $manifest = [];
        foreach ($sections as $name => $section) {
            $manifest[] = ['name' => $name, 'schemaVersion' => $section['schemaVersion'], 'sha256' => self::digest($section)->digits];
        }

        return $manifest;
    }

    /** @param array<string, mixed> $value */
    private static function digest(array $value): Sha256
    {
        return Sha256::of(json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
