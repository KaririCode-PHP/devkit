<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Names the rules of `kcode perf:audit`, and says what each one flags and how to correct it. Each one flags a loop
 * whose cost grows with the square of the array it works on, and each has a proof: the workloads under
 * tests/Fixtures/performance/<rule>/ that tests/performance-proof.php measures (ADR-027).
 *
 * @internal
 */
enum PerformanceRule: string
{
    case LinearSearchOfGrowingArray = 'KC-PERF-001';
    case MergeAccumulation = 'KC-PERF-002';
    case ShiftDrainedQueue = 'KC-PERF-003';
    case UnshiftAccumulation = 'KC-PERF-004';
    case KeySearchOverKeyList = 'KC-PERF-005';
    case SpliceDrainedQueue = 'KC-PERF-006';
    case SpreadAccumulation = 'KC-PERF-007';
    case UnionAccumulation = 'KC-PERF-008';

    /** What the rule flags. */
    public function summary(): string
    {
        return match ($this) {
            self::LinearSearchOfGrowingArray => 'in_array() or array_search() searches an array the same loop appends to',
            self::MergeAccumulation => 'array_merge() copies the array it accumulates into on each iteration',
            self::ShiftDrainedQueue => 'array_shift() renumbers the queue the loop tests on each iteration',
            self::UnshiftAccumulation => 'array_unshift() moves every element of the array the loop keeps on each iteration',
            self::KeySearchOverKeyList => 'in_array() over array_keys() copies and scans every key of the map on each test',
            self::SpliceDrainedQueue => 'array_splice($a, 0, 1) renumbers the queue the loop keeps on each iteration',
            self::SpreadAccumulation => 'the spread operator copies the array it accumulates into on each iteration',
            self::UnionAccumulation => 'the union operator copies the array it accumulates into on each iteration',
        };
    }

    /** The linear form the proof measures against the flagged one. */
    public function remedy(): string
    {
        return match ($this) {
            self::LinearSearchOfGrowingArray => 'Keep the seen values as keys and test them with isset().',
            self::MergeAccumulation => 'Collect the parts in a list and merge them once after the loop: array_merge(...$parts).',
            self::ShiftDrainedQueue => 'Read the queue through an index that moves forward, or use SplQueue.',
            self::UnshiftAccumulation => 'Append with $a[] = and call array_reverse() once after the loop.',
            self::KeySearchOverKeyList => 'Test the key with isset($map[$k]), or with array_key_exists($k, $map) when a value may be null.',
            self::SpliceDrainedQueue => 'Read the queue through an index that moves forward, or use SplQueue.',
            self::SpreadAccumulation => 'Append with $a[] = $x, or collect the parts and spread them once after the loop.',
            self::UnionAccumulation => 'Assign the new key with $a[$k] = $v; test array_key_exists() first to keep an existing value, as the union does.',
        };
    }
}
