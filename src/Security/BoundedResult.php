<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

final readonly class BoundedResult
{
    public function __construct(
        public ExecutionOutcome $outcome,
        public ?int $exitCode,
        public string $stdout,
        public string $stderr,
    ) {
    }
}
