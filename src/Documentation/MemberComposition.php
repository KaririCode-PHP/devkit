<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The properties, constants and enum cases a declaration has: every one of them when there is no issue, and
 * only those it declares otherwise.
 *
 * @internal
 */
final readonly class MemberComposition
{
    /**
     * @param list<ComposedMember> $members
     * @param list<MemberCompositionIssue> $issues
     */
    public function __construct(
        public string $name,
        public array $members,
        public array $issues,
    ) {}
}
