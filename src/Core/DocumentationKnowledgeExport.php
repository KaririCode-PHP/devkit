<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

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
        $architecture = new DocumentationArchitecture()->build($declarations['symbols']);
        $traceability = new DocumentationTraceability()->build($root);
        $examples = new DocumentationQuality()->verifyExamples($root);
        $lint = new DocumentationLint()->check($root);
        $references = new DocumentationReferences()->check($root);
        $sections = [
            'inventory' => $inventory,
            'declarations' => $declarations,
            'architecture' => $architecture,
            'traceability' => $traceability,
            'examples' => $examples,
            'lint' => $lint,
            'references' => $references,
        ];

        $issues = [];
        foreach ([
            'inventory' => $inventory['issues'],
            'traceability' => $traceability['issues'],
            'examples' => $examples['issues'],
            'lint' => $lint['issues'],
            'references' => $references['issues'],
        ] as $section => $messages) {
            foreach ($messages as $message) {
                $issues[] = $section . ': ' . $message;
            }
        }

        $revision = null;
        if ($verifyProvenance) {
            $provenance = new DocumentationProvenance()->verify($root);
            $sections['provenance'] = $provenance;
            $revision = $provenance['revision'];
            foreach ($provenance['issues'] as $message) {
                $issues[] = 'provenance: ' . $message;
            }
            if (null !== $releaseTag) {
                $release = new DocumentationReleaseIdentity()->verify($root, $releaseTag, $revision);
                $sections['release'] = $release;
                foreach ($release['issues'] as $message) {
                    $issues[] = 'release: ' . $message;
                }
            }
        }

        if ($inventory !== $this->inventory->discover($root)) {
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
            'package' => $inventory['package'],
            'revision' => $revision,
            'provenanceRequested' => $verifyProvenance,
            'sourceCount' => \count($inventory['sources']),
            'inventorySha256' => $this->digest($inventory),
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
