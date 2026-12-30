<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Writes a collected stack profile as the JSON document of `kcode perf:profile` (schema 1.0).
 *
 * @internal
 */
final class StackProfileRecord
{
    /** @return array<string, mixed> */
    public static function fields(StackProfile $profile): array
    {
        return [
            'schema_version' => '1.0',
            'command' => 'perf:profile',
            'status' => 'collected',
            'workload_sha256' => $profile->workloadSha256->digits,
            'provider' => StackProfile::PROVIDER,
            'provider_version' => $profile->providerVersion,
            'php_version' => $profile->phpVersion,
            'period_ms' => $profile->periodMs,
            'sample_records' => $profile->sampleRecords,
            'dropped_records' => $profile->droppedRecords,
            'stacks' => $profile->stacks,
        ];
    }
}
