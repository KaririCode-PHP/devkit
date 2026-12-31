<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The methods a declaration has, by lower-case name: every one of them when there is no issue, and otherwise only those
 * it declares, or none when the project declares its name more than once.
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
