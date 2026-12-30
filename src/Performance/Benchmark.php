<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * A named workload of `kcode perf:cachegrind`. With a reference, the gate compares its instructions
 * over the reference's, both measured in the same run: a ratio that a new PHP build moves far less
 * than it moves the counts themselves.
 *
 * @internal
 */
final readonly class Benchmark
{
    public function __construct(
        public string $name,
        public Workload $workload,
        public ?string $reference = null,
    ) {}
}
