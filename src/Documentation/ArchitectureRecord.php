<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the dependency graph of a project as the document of `docs:architecture` (schema 1.1).
 *
 * @internal
 */
final class ArchitectureRecord
{
    /** @return array<string, mixed> */
    public static function fields(Architecture $architecture): array
    {
        return [
            'schemaVersion' => KnowledgeSection::Architecture->version(),
            'nodes' => array_map(self::node(...), $architecture->nodes),
            'edges' => array_map(DependencyRecord::fields(...), $architecture->edges),
            'cycles' => $architecture->cycles,
            'ambiguous' => $architecture->ambiguous,
            'namespaces' => [
                'nodes' => array_map(self::namespaceNode(...), $architecture->namespaces->nodes),
                'edges' => array_map(ReferenceCountRecord::fields(...), $architecture->namespaces->edges),
                'cycles' => $architecture->namespaces->cycles,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function node(SymbolCoupling $coupling): array
    {
        $symbol = $coupling->symbol;

        return [
            'name' => $symbol->name,
            'kind' => $symbol->kind->value,
            'abstract' => $symbol->isAbstract(),
            'path' => $symbol->source->path,
            'line' => $symbol->line,
            'sha256' => $symbol->source->sha256->digits,
            'incoming' => $coupling->incoming,
            'outgoing' => $coupling->outgoing,
            'external' => $coupling->external,
            'ambiguous' => $coupling->ambiguous,
        ];
    }

    /** @return array<string, mixed> */
    private static function namespaceNode(NamespaceMetrics $metrics): array
    {
        return [
            'name' => $metrics->name,
            'declarations' => $metrics->declarations,
            'classLike' => $metrics->classLike,
            'abstract' => $metrics->abstract,
            'incoming' => $metrics->incoming,
            'outgoing' => $metrics->outgoing,
            'instability' => $metrics->instability,
            'abstractness' => $metrics->abstractness,
            'distance' => $metrics->distance,
        ];
    }
}
