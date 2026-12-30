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
}
