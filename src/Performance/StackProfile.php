<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Holds the stack samples that Excimer collected in one run of a workload, for `kcode perf:profile` to publish. The
 * period and the number of samples are checked; the rest is what the probe wrote beside them, and nothing is judged by
 * it.
 *
 * @internal
 */
final readonly class StackProfile
{
    /** The PHP extension that takes the samples. */
    public const string PROVIDER = 'excimer';

    /** @param array<array-key, mixed> $stacks */
    public function __construct(
        public Sha256 $workloadSha256,
        public int $periodMs,
        public int $sampleRecords,
        public mixed $droppedRecords,
        public mixed $providerVersion,
        public mixed $phpVersion,
        public array $stacks,
    ) {}
}
