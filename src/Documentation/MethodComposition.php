<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The methods a declaration has, by lower-case name: every one of them when there is no issue, and only
 * those it declares otherwise.
 *
 * @internal
 */
final readonly class MethodComposition
{
    /**
     * @param array<string, ComposedMethod> $methods
     * @param list<CompositionIssue> $issues
     */
    public function __construct(
        public string $name,
        public array $methods,
        public array $issues,
    ) {}
}
