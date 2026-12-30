<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * The exit status the specification gives each outcome of a check (§24.1).
 *
 * @internal
 */
final readonly class SpecificationExitStatus
{
    public function __construct(
        public int $passed,
        public int $failed,
        public int $incomplete,
    ) {}

    public function of(CheckOutcome $outcome): int
    {
        return match ($outcome) {
            CheckOutcome::Passed => $this->passed,
            CheckOutcome::Failed => $this->failed,
            CheckOutcome::Incomplete => $this->incomplete,
        };
    }
}
