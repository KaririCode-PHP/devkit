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
    /** The schema version of the envelope around the sections. */
    public const string SCHEMA_VERSION = '1.0';

    /** @return array<string, mixed> */
    public static function fields(KnowledgeExport $export): array
    {
        $inventory = InventoryRecord::fields($export->inventory);
        $sections = [KnowledgeSection::Inventory->value => $inventory, ...self::sections($export)];

        return [
            'schemaVersion' => self::SCHEMA_VERSION,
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
            KnowledgeSection::Declarations->value => DeclarationsRecord::fields($export->declarations),
            KnowledgeSection::Architecture->value => ArchitectureRecord::fields($export->architecture),
            KnowledgeSection::Traceability->value => TraceabilityRecord::fields($export->traceability),
            KnowledgeSection::Examples->value => ExampleVerificationRecord::fields($export->examples),
            KnowledgeSection::Lint->value => LintRecord::fields($export->lint),
            KnowledgeSection::References->value => AnchorRecord::fields($export->references),
        ];
        if ($export->provenance instanceof ProvenanceReport) {
            $sections[KnowledgeSection::Provenance->value] = ProvenanceRecord::fields($export->provenance);
        }
        if ($export->release instanceof ReleaseReport) {
            $sections[KnowledgeSection::Release->value] = ReleaseRecord::fields($export->release);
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
