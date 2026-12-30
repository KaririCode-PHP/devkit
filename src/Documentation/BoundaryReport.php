<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The boundaries a project was checked against, and every dependency that crosses one of them.
 *
 * @internal
 */
final readonly class BoundaryReport
{
    /**
     * @param list<Boundary> $rules
     * @param list<BoundaryViolation> $violations
     */
    public function __construct(
        public array $rules,
        public array $violations,
    ) {}
}
