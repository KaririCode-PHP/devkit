<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Several components joined by their knowledge exports: their declarations in the order of the names, and what
 * the references between them lead to.
 *
 * @internal
 */
final readonly class Federation
{
    /** Whether every export was admitted, and there was one. */
    public bool $passed;

    /**
     * @param list<AdmittedExport> $components In the order of their packages
     * @param list<ComponentSymbol> $symbols
     * @param list<ComponentDependency> $dependencies
     * @param list<string> $issues
     */
    public function __construct(
        public bool $publicationRequired,
        public array $components,
        public array $symbols,
        public array $dependencies,
        public ComponentGraph $graph,
        public array $issues,
    ) {
        $this->passed = [] === $issues && [] !== $components;
    }
}
