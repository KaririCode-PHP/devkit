<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * The algorithmic cost (§13.3) and the instruction gate (§13.4) of the KaririCode Specification, as
 * `rules.performance` of its manifest states them: the rules a loop is checked against, the exponents
 * that prove each, and the defaults of the gate. kcode applies these values and keeps no copy of them:
 * `kcode perf:cachegrind` takes its default modes, tolerance and warm-up from here, and the tests check
 * the rules of `kcode perf:audit` and the names of both commands against them.
 *
 * @internal
 */
final readonly class SpecificationPerformance
{
    /**
     * @param non-empty-list<string> $rules        The rules of §13.3, such as `KC-PERF-001`, in the order of the manifest
     * @param non-empty-list<string> $proofModes   The modes a proof counts the instructions in
     * @param non-empty-list<string> $modes        The modes a count can name
     * @param non-empty-list<string> $defaultModes The modes the gate measures when a component names none
     */
    public function __construct(
        public array $rules,
        public float $quadraticAtLeast,
        public float $linearAtMost,
        public array $proofModes,
        public array $modes,
        public array $defaultModes,
        public float $tolerance,
        public float $toleranceCeiling,
        public int $warmup,
        public string $auditCommand,
        public string $auditBaselineSetting,
        public string $gateCommand,
        public string $benchmarksSetting,
    ) {}
}
