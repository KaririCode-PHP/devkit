<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What keeps the members of a declaration from being all known: the reason, and the type it was found at.
 *
 * @internal
 */
final readonly class MemberCompositionIssue
{
    public function __construct(
        public MemberCompositionProblem $reason,
        public string $target,
    ) {}
}
