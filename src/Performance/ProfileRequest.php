<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Holds what the command line of `kcode perf:profile` asks for.
 *
 * @internal
 */
final readonly class ProfileRequest
{
    /** @param string $script The real path of the workload, inside the project */
    public function __construct(
        public string $script,
        public int $periodMs,
        public bool $json,
    ) {}
}
