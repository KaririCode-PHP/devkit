<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\InventoryRecord;
use KaririCode\Devkit\Documentation\KnowledgeExport;
use KaririCode\Devkit\Documentation\ReleaseTag;
use KaririCode\Devkit\Exception\ChangedDocumentationInventoryException;
use KaririCode\Devkit\ValueObject\Refusal;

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
     * @return ($releaseTag is null ? KnowledgeExport : KnowledgeExport|Refusal) Why there is no export, when the tag names no version
     */
    public function build(string $root, bool $verifyProvenance = false, ?string $releaseTag = null): KnowledgeExport|Refusal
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
            $tag = ReleaseTag::tryFrom($releaseTag ?? '');
            if (null !== $releaseTag && ! $tag instanceof ReleaseTag) {
                return new Refusal('Expected a version tag such as v1.2.3.');
            }
            $release = $tag instanceof ReleaseTag ? new DocumentationReleaseIdentity()->verify($root, $tag, $provenance->head->revision) : null;
        }

        if (InventoryRecord::fields($inventory) !== InventoryRecord::fields($this->inventory->discover($root))) {
            throw ChangedDocumentationInventoryException::changedDuringExport();
        }

        return new KnowledgeExport($inventory, $declarations, $architecture, $traceability, $examples, $lint, $references, $provenance, $release);
    }
}
