<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Every class, interface and trait that a declaration reaches, in the order they are reached; complete only
 * without an issue.
 *
 * @internal
 */
final readonly class Hierarchy
{
    /**
     * @param list<string> $ancestors
     * @param list<string> $interfaces
     * @param list<string> $traits
     * @param list<HierarchyIssue> $issues
     */
    public function __construct(
        public string $name,
        public array $ancestors,
        public array $interfaces,
        public array $traits,
        public array $issues,
    ) {}
}
