<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Exception\PerformanceRunFailureException;

/**
 * The instructions of one steady pass of a workload in one mode: the run with one more pass less
 * the run with one pass fewer. Both runs report the cycle collector's runs, which move a count
 * without changing the program.
 */
final readonly class SteadyPass
{
    public int $instructions;

    public function __construct(
        public RunMode $mode,
        public InstructionRun $shorter,
        public InstructionRun $longer,
    ) {
        if ($shorter->record->phpVersion !== $longer->record->phpVersion) {
            throw PerformanceRunFailureException::inconsistentRuntime();
        }
        if (null !== $mode->refusal($shorter->record)) {
            throw PerformanceRunFailureException::unexpectedMode($mode, $shorter->record);
        }
        if (null !== $mode->refusal($longer->record)) {
            throw PerformanceRunFailureException::unexpectedMode($mode, $longer->record);
        }
        if ($longer->instructions <= $shorter->instructions) {
            throw PerformanceRunFailureException::noMeasuredDelta($shorter->instructions, $longer->instructions);
        }
        $this->instructions = $longer->instructions - $shorter->instructions;
    }

    /** @return array{mode: string, instructions: int, runs: list<int>, gc_runs: list<int>, php_version: string} */
    public function toArray(): array
    {
        return [
            'mode' => $this->mode->value,
            'instructions' => $this->instructions,
            'runs' => [$this->shorter->instructions, $this->longer->instructions],
            'gc_runs' => [$this->shorter->record->gcRuns, $this->longer->record->gcRuns],
            'php_version' => $this->longer->record->phpVersion,
        ];
    }
}
