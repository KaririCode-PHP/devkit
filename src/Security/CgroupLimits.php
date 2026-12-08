<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;

final readonly class CgroupLimits
{
    public function __construct(
        public int $memoryBytes,
        public int $processes,
        public int $cpuQuotaMicros,
    ) {
        if ($memoryBytes < 16_777_216 || $memoryBytes > 8_589_934_592
            || $processes < 1 || $processes > 512
            || $cpuQuotaMicros < 1000 || $cpuQuotaMicros > 800_000) {
            throw new InvalidArgumentException('Invalid cgroup resource limits.');
        }
    }

    /** @return array<string, string> */
    public function controls(): array
    {
        return [
            'memory.max' => (string) $this->memoryBytes,
            'memory.swap.max' => '0',
            'memory.oom.group' => '1',
            'pids.max' => (string) $this->processes,
            'cpu.max' => $this->cpuQuotaMicros . ' 100000',
            'cgroup.max.descendants' => '0',
        ];
    }
}
