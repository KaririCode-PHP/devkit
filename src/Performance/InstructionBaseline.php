<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Holds the committed instruction counts that `kcode perf:cachegrind` compares against: per lane (`<benchmark>/<mode>`)
 * the instructions of one steady pass and, for a benchmark with a reference, their ratio to the reference's. Counts
 * belong to one PHP build, so the file names the PHP version that measured it. Only a reviewed commit changes it.
 *
 * @internal
 */
final readonly class InstructionBaseline
{
    /** @param array<string, BaselineLane> $lanes By lane */
    public function __construct(
        public string $phpVersion,
        public array $lanes,
    ) {}
}
