<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Exception\PerformanceRunFailureException;

/**
 * Gives the instructions of one steady pass of a workload in one mode: the run with one more pass less the run with one
 * pass fewer. Both runs report the cycle collector's runs, which move a count without changing the program.
 *
 * @internal
 */
final readonly class SteadyPass
{
    public int $instructions;

    public function __construct(
        public RunMode $mode,
        public InstructionRun $shorter,
        public InstructionRun $longer,
    ) {
        if ($longer->instructions <= $shorter->instructions) {
            throw PerformanceRunFailureException::noMeasuredDelta($shorter->instructions, $longer->instructions);
        }
        $this->instructions = $longer->instructions - $shorter->instructions;
    }
}
