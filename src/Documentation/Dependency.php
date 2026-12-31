<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A dependency that a declaration states: on what, how, where, and in which of its members, if in one.
 *
 * @internal
 */
final readonly class Dependency
{
    public function __construct(
        public string $from,
        public string $to,
        public DependencyRelation $relation,
        public string $path,
        public int $line,
        public ?string $member,
        public DependencyStatus $status,
    ) {}
}
