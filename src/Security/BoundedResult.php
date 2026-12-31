<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * How a provider process ended and what it wrote, within its limits.
 *
 * @internal
 */
final readonly class BoundedResult
{
    public function __construct(
        public ExecutionOutcome $outcome,
        public ?int $exitCode,
        public string $stdout,
        public string $stderr,
    ) {}

    /** A run that did not complete. What it wrote is not valid provider evidence, so none of it is given. */
    public static function incomplete(ExecutionOutcome $outcome): self
    {
        return new self($outcome, null, '', '');
    }
}
