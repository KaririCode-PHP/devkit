<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Holds the instructions that Valgrind counted in one run of a workload, and what the process reported about itself.
 *
 * @internal
 */
final readonly class InstructionRun
{
    public function __construct(
        public int $instructions,
        public RuntimeRecord $record,
    ) {}
}
