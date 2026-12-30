<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\AnchorRecord;
use KaririCode\Devkit\Documentation\ArchitectureRecord;
use KaririCode\Devkit\Documentation\DeclarationsRecord;
use KaririCode\Devkit\Documentation\ExampleVerificationRecord;
use KaririCode\Devkit\Documentation\InventoryRecord;
use KaririCode\Devkit\Documentation\LintRecord;
use KaririCode\Devkit\Documentation\ProvenanceRecord;
use KaririCode\Devkit\Documentation\ReleaseRecord;
use KaririCode\Devkit\Documentation\TraceabilityRecord;
use KaririCode\Devkit\Exception\ChangedDocumentationInventoryException;

/**
 * Versioned, deterministic interchange of scoped engineering knowledge.
 *
 * @internal
 */
final readonly class DocumentationKnowledgeExport
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    /** @return array<string, mixed> */
    public function build(string $root, bool $verifyProvenance = false, ?string $releaseTag = null): array
    {
        $verifyProvenance = $verifyProvenance || null !== $releaseTag;
        $inventory = $this->inventory->discover($root);
        $declarations = new DocumentationSymbols()->extract($root);
        $architecture = new DocumentationArchitecture()->build($declarations->symbols);
        $traceability = new DocumentationTraceability()->build($root);
        $examples = new DocumentationQuality()->verifyExamples($root);
        $lint = new DocumentationLint()->check($root);
        $references = new DocumentationReferences()->check($root);
        $sections = [
            'inventory' => InventoryRecord::fields($inventory),
            'declarations' => DeclarationsRecord::fields($declarations),
            'architecture' => ArchitectureRecord::fields($architecture),
            'traceability' => TraceabilityRecord::fields($traceability),
            'examples' => ExampleVerificationRecord::fields($examples),
            'lint' => LintRecord::fields($lint),
            'references' => AnchorRecord::fields($references),
        ];

        $issues = [];
        foreach ([
            'inventory' => $inventory->issues,
            'traceability' => $traceability->issues,
            'examples' => $examples->issues,
            'lint' => $lint->issues,
            'references' => $references->issues,
        ] as $section => $messages) {
            foreach ($messages as $message) {
                $issues[] = $section . ': ' . $message;
            }
        }

        $revision = null;
        if ($verifyProvenance) {
            $provenance = new DocumentationProvenance()->verify($root);
            $sections['provenance'] = ProvenanceRecord::fields($provenance);
            $revision = $provenance->head->revision;
            foreach ($provenance->issues as $message) {
                $issues[] = 'provenance: ' . $message;
            }
            if (null !== $releaseTag) {
                $release = new DocumentationReleaseIdentity()->verify($root, $releaseTag, $revision);
                $sections['release'] = ReleaseRecord::fields($release);
                foreach ($release->issues as $message) {
                    $issues[] = 'release: ' . $message;
                }
            }
        }

        if ($sections['inventory'] !== InventoryRecord::fields($this->inventory->discover($root))) {
            throw ChangedDocumentationInventoryException::changedDuringExport();
        }

        $manifest = [];
        foreach ($sections as $name => $section) {
            $manifest[] = [
                'name' => $name,
                'schemaVersion' => $section['schemaVersion'],
                'sha256' => $this->digest($section),
            ];
        }

        return [
            'schemaVersion' => '1.0',
            'package' => $sections['inventory']['package'],
            'revision' => $revision,
            'provenanceRequested' => $verifyProvenance,
            'sourceCount' => \count($inventory->sources),
            'inventorySha256' => $this->digest($sections['inventory']),
            'sectionsSha256' => $this->digest($sections),
            'manifest' => $manifest,
            'sections' => $sections,
            'passed' => [] === $issues,
            'issues' => $issues,
        ];
    }

    /** @param array<array-key, mixed> $value */
    private function digest(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
