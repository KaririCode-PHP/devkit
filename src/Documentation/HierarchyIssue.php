<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A relation of a hierarchy that could not be followed, and why.
 *
 * @internal
 */
final readonly class HierarchyIssue
{
    public function __construct(
        public string $from,
        public HierarchyRelation $relation,
        public string $target,
        public CompositionProblem $reason,
    ) {}
}
