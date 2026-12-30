<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * The stack samples Excimer collected in one run of a workload. The period and the number of samples are checked;
 * the rest is what the probe wrote beside them, which `kcode perf:profile` publishes and judges nothing by.
 *
 * @internal
 */
final readonly class StackProfile
{
    /** @param array<array-key, mixed> $stacks */
    public function __construct(
        public string $workloadSha256,
        public int $periodMs,
        public int $sampleRecords,
        public mixed $droppedRecords,
        public mixed $providerVersion,
        public mixed $phpVersion,
        public array $stacks,
    ) {}
}
