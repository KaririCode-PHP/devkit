<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A dependency that crosses a forbidden boundary, which fails `docs:architecture`.
 *
 * @internal
 */
final readonly class BoundaryViolation
{
    public function __construct(
        public Boundary $rule,
        public Dependency $edge,
    ) {}
}
