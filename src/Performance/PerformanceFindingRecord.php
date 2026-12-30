<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Projects a performance finding into its versioned record, which PerformanceFindingReader reads back.
 *
 * @internal
 */
final class PerformanceFindingRecord
{
    /** @return array<string, mixed> */
    public static function fields(PerformanceFinding $finding): array
    {
        return [
            'schema_version' => '1.0',
            'provider' => 'devkit-perf-audit',
            'provider_version' => $finding->providerVersion,
            'provider_sha256' => $finding->providerSha256,
            'rule' => $finding->rule->value,
            'subject' => $finding->subject,
            'line' => $finding->line,
            'occurrence' => $finding->occurrence,
        ];
    }
}
