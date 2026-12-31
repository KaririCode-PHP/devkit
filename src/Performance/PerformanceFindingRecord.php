<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Writes a performance finding as its versioned record, which PerformanceFindingReader reads back.
 *
 * @internal
 */
final class PerformanceFindingRecord
{
    public const string SCHEMA_VERSION = '1.0';

    /** The name of the scanner that resources/quality/perf-audit.php is. */
    public const string PROVIDER = 'devkit-perf-audit';

    /** @return array<string, mixed> */
    public static function fields(PerformanceFinding $finding): array
    {
        return [
            'schema_version' => self::SCHEMA_VERSION,
            'provider' => self::PROVIDER,
            'provider_version' => $finding->providerVersion->text,
            'provider_sha256' => $finding->providerSha256->digits,
            'rule' => $finding->rule->value,
            'subject' => $finding->subject,
            'line' => $finding->line,
            'occurrence' => $finding->occurrence,
        ];
    }
}
