<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\InventoryRecord;
use KaririCode\Devkit\Documentation\KnowledgeExport;
use KaririCode\Devkit\Documentation\ReleaseTag;
use KaririCode\Devkit\Exception\ChangedDocumentationInventoryException;

/**
 * Collects what `docs:export` publishes of a project: its sources, declarations, dependencies and traceability links,
 * and the results of its checks. The sources are listed again at the end, and an export whose sources changed meanwhile
 * is refused.
 *
 * @internal
 */
final readonly class DocumentationKnowledgeExport
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    /**
     * @param ?string $releaseTag The tag as the command line gives it. It is read here, once the provenance is known,
     *                            because its refusal comes after those of the sources and of the provenance.
     */
    public function build(string $root, bool $verifyProvenance = false, ?string $releaseTag = null): KnowledgeExport
    {
        $inventory = $this->inventory->discover($root);
        $declarations = new DocumentationSymbols()->extract($root);
        $architecture = new DocumentationArchitecture()->build($declarations->symbols);
        $traceability = new DocumentationTraceability()->build($root);
        $examples = new DocumentationQuality()->verifyExamples($root);
        $lint = new DocumentationLint()->check($root);
        $references = new DocumentationReferences()->check($root);
        $provenance = null;
        $release = null;
        if ($verifyProvenance || null !== $releaseTag) {
            $provenance = new DocumentationProvenance()->verify($root);
            $release = null === $releaseTag ? null : new DocumentationReleaseIdentity()->verify($root, ReleaseTag::from($releaseTag), $provenance->head->revision);
        }

        if (InventoryRecord::fields($inventory) !== InventoryRecord::fields($this->inventory->discover($root))) {
            throw ChangedDocumentationInventoryException::changedDuringExport();
        }

        return new KnowledgeExport($inventory, $declarations, $architecture, $traceability, $examples, $lint, $references, $provenance, $release);
    }
}
