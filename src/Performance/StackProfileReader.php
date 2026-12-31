<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidPerfProfileEvidenceException;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Reads the stack profile of a workload from the record that the Excimer probe leaves when the process ends.
 *
 * @internal
 */
final class StackProfileReader
{
    /**
     * @param array<array-key, mixed> $input
     * @param int                     $periodMs       The period asked for: a record of another one is not of this run
     * @param Sha256                  $workloadSha256 The digest of the workload before it ran
     */
    public static function read(array $input, int $periodMs, Sha256 $workloadSha256): StackProfile
    {
        if (StackProfile::PROVIDER !== ($input['provider'] ?? null) || $periodMs !== ($input['period_ms'] ?? null)) {
            throw InvalidPerfProfileEvidenceException::unusableRecord();
        }

        return new StackProfile(
            workloadSha256: $workloadSha256,
            periodMs: $periodMs,
            sampleRecords: self::samples($input['sample_records'] ?? null),
            droppedRecords: $input['dropped_records'] ?? null,
            providerVersion: $input['provider_version'] ?? null,
            phpVersion: $input['php_version'] ?? null,
            stacks: self::stacks($input['stacks'] ?? null),
        );
    }

    private static function samples(mixed $value): int
    {
        $samples = Decoded::int($value) ?? 0;

        return $samples > 0 ? $samples : throw InvalidPerfProfileEvidenceException::noValidSamples();
    }

    /** @return array<array-key, mixed> */
    private static function stacks(mixed $value): array
    {
        $stacks = Decoded::array($value) ?? [];

        return [] !== $stacks ? $stacks : throw InvalidPerfProfileEvidenceException::noValidSamples();
    }
}
