<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What stops the composition of the methods of a declaration: the type or method concerned, and why.
 *
 * @internal
 */
final readonly class CompositionIssue
{
    public function __construct(
        public string $owner,
        public string $target,
        public CompositionProblem $reason,
    ) {}
}
