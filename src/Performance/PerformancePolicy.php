<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Tells `kcode perf:audit` which rules a project leaves out and which file holds its accepted findings, as the
 * `performance` entry of devkit.php says. BenchmarkPlan holds the rest of the entry.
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
