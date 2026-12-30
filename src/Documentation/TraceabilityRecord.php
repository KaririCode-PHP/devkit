<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Encodes the traceability of a project as the document of `docs:traceability` (schema 1.0).
 *
 * @internal
 */
final class TraceabilityRecord
{
    /** @return array<string, mixed> */
    public static function fields(Traceability $traceability): array
    {
        return [
            'schemaVersion' => KnowledgeSection::Traceability->version(),
            'configured' => $traceability->manifestSha256 instanceof Sha256,
            'manifestSha256' => $traceability->manifestSha256?->digits,
            'sources' => array_map(EndpointRecord::fields(...), $traceability->sources),
            'contracts' => array_map(EndpointRecord::fields(...), $traceability->contracts),
            'links' => array_map(self::link(...), $traceability->links),
            'issues' => $traceability->issues,
        ];
    }

    /** @return array<string, mixed> */
    private static function link(TraceLink $link): array
    {
        return ['relation' => $link->relation->value, 'from' => EndpointRecord::fields($link->from), 'to' => EndpointRecord::fields($link->to)];
    }
}
