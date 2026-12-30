<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A dependency that a boundary forbids.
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
