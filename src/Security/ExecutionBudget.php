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
    /** The longest time limit a run may have: five minutes. */
    public const int MAX_TIMEOUT_MS = 300_000;

    /** The most output a run may be allowed: 16 MiB. */
    public const int MAX_OUTPUT_BYTES = 16_777_216;

    public function __construct(
        public int $timeoutMs,
        public int $outputBytes,
    ) {}
}
