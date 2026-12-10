<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * The rules of `kcode perf:audit`. Each one flags a loop whose cost grows with the square of the
 * array it works on, and each has a proof: the workloads under tests/Fixtures/performance/<rule>/
 * that tests/performance-proof.php measures (ADR-027).
 */
enum PerformanceRule: string
{
    case LinearSearchOfGrowingArray = 'KC-PERF-001';
    case MergeAccumulation = 'KC-PERF-002';
    case ShiftDrainedQueue = 'KC-PERF-003';

    /** What the rule flags. */
    public function summary(): string
    {
        return match ($this) {
            self::LinearSearchOfGrowingArray => 'in_array() or array_search() searches an array the same loop appends to',
            self::MergeAccumulation => 'array_merge() copies the array it accumulates into on each iteration',
            self::ShiftDrainedQueue => 'array_shift() renumbers the queue the loop tests on each iteration',
        };
    }

    /** The linear form the proof measures against the flagged one. */
    public function remedy(): string
    {
        return match ($this) {
            self::LinearSearchOfGrowingArray => 'Keep the seen values as keys and test them with isset().',
            self::MergeAccumulation => 'Collect the parts in a list and merge them once after the loop: array_merge(...$parts).',
            self::ShiftDrainedQueue => 'Read the queue through an index that moves forward, or use SplQueue.',
        };
    }
}
