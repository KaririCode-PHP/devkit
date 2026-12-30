<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Exception\InvalidPerformanceWorkloadException;

/**
 * Describes a PHP script that repeats one unit of work: it receives the number of passes as its first argument, then
 * its own arguments. InstructionCounter runs it with `warmup + 1` and `warmup + 2` passes; the difference is one steady
 * pass, free of start-up, compilation and warm-up. The warm-up a benchmark leaves out is the one of the specification
 * (§13.4), which BenchmarkPlan gives.
 *
 * @internal
 */
final readonly class Workload
{
    private const int MAX_WARMUP = 100;

    /**
     * @param string       $script    The absolute path of the script
     * @param list<string> $arguments Its arguments after the number of passes
     * @param int          $warmup    The passes run before the measured one, 0 to 100
     */
    public function __construct(
        public string $script,
        public array $arguments,
        public int $warmup,
    ) {
        if (! str_starts_with($script, '/') || ! self::allowsWarmup($warmup)) {
            throw InvalidPerformanceWorkloadException::invalidScriptOrWarmup();
        }
    }

    /** Whether a workload may run that many passes before the measured one. */
    public static function allowsWarmup(int $passes): bool
    {
        return $passes >= 0 && $passes <= self::MAX_WARMUP;
    }
}
