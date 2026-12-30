<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * The bounds of one bounded run: its time limit, and the bytes its standard output and standard error may hold
 * together. BoundedExecutor checks them when it is asked to run.
 *
 * @internal
 */
final readonly class ExecutionBudget
{
    public function __construct(
        public int $timeoutMs,
        public int $outputBytes,
    ) {}
}
