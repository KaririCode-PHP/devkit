<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * The part of the `performance` entry of devkit.php that `kcode perf:audit` reads: the rules it
 * leaves out and the baseline of accepted findings. BenchmarkPlan reads the rest.
 *
 * @internal
 */
final readonly class PerformancePolicy
{
    /** @param list<PerformanceRule> $disabledRules */
    public function __construct(
        public array $disabledRules = [],
        public ?string $baseline = null,
    ) {}

    public function isDisabled(PerformanceRule $rule): bool
    {
        return \in_array($rule, $this->disabledRules, true);
    }
}
