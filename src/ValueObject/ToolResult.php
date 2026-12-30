<?php

declare(strict_types=1);

namespace KaririCode\Devkit\ValueObject;

/**
 * Holds how one run of a tool ended: its exit status, what it printed and how long it took.
 *
 * @internal
 *
 * @since 1.0.0
 */
final readonly class ToolResult
{
    /** The decimals of a time in seconds: a report gives it to the millisecond. */
    public const int DECIMALS = 3;

    public bool $success;

    /**
     * @param bool $timedOut Whether the process was stopped at its time limit; it then has exit code 124 and
     *                       the output it wrote before
     */
    public function __construct(
        public string $toolName,
        public int $exitCode,
        public string $stdout,
        public string $stderr,
        public float $elapsedSeconds,
        public bool $timedOut = false,
    ) {
        $this->success = 0 === $exitCode && ! $timedOut;
    }

    public function output(): string
    {
        $combined = trim($this->stdout . "\n" . $this->stderr);

        return '' !== $combined ? $combined : '(no output)';
    }
}
