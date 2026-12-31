<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes a federation as the document of `docs:federate` (schema 1.1).
 *
 * @internal
 */
final class FederationRecord
{
    /** @return array<string, mixed> */
    public static function fields(Federation $federation): array
    {
        return [
            'schemaVersion' => '1.1',
            'publicationRequired' => $federation->publicationRequired,
            'components' => array_map(self::component(...), $federation->components),
            'symbols' => array_map(self::symbol(...), $federation->symbols),
            'dependencies' => array_map(self::dependency(...), $federation->dependencies),
            'componentGraph' => [
                'nodes' => array_map(self::node(...), $federation->graph->nodes),
                'edges' => array_map(ReferenceCountRecord::fields(...), $federation->graph->edges),
                'cycles' => $federation->graph->cycles,
            ],
            'passed' => $federation->passed,
            'issues' => $federation->issues,
        ];
    }

    /** @return array<string, mixed> */
    private static function component(AdmittedExport $export): array
    {
        return ['package' => $export->package->name, 'revision' => $export->revision?->digits, 'tag' => $export->tag?->name, 'sha256' => $export->sha256->digits];
    }

    /** @return array<string, mixed> */
    private static function symbol(ComponentSymbol $symbol): array
    {
        return ['package' => $symbol->package->name, ...SymbolIdentityRecord::fields($symbol->symbol)];
    }

    /** @return array<string, mixed> */
    private static function dependency(ComponentDependency $dependency): array
    {
        return [
            'reference' => ['package' => $dependency->package->name, ...ReferenceRecord::fields($dependency->reference)],
            'target' => $dependency->target instanceof ComponentSymbol ? self::symbol($dependency->target) : null,
            'status' => $dependency->status->value,
        ];
    }

    /** @return array<string, mixed> */
    private static function node(ComponentCoupling $coupling): array
    {
        return ['package' => $coupling->package->name, 'incoming' => $coupling->incoming, 'outgoing' => $coupling->outgoing];
    }
}
