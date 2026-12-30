<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the coverage of the traceability links as the document of `docs:traceability:coverage` (schema 1.0).
 *
 * @internal
 */
final class TraceabilityCoverageRecord
{
    /** @return array<string, mixed> */
    public static function fields(TraceabilityCoverage $coverage): array
    {
        return [
            'schemaVersion' => '1.0',
            'targets' => array_map(self::target(...), $coverage->targets),
            'total' => \count($coverage->targets),
            'implemented' => $coverage->implemented,
            'verified' => $coverage->verified,
            'linked' => $coverage->linked,
            'percentage' => $coverage->percentage?->value,
            'issues' => $coverage->issues,
        ];
    }

    /** @return array<string, mixed> */
    private static function target(TraceTarget $target): array
    {
        return ['target' => EndpointRecord::fields($target->endpoint), 'implemented' => $target->implemented, 'verified' => $target->verified];
    }
}
