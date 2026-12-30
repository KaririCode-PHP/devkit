<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The declarations of a project with the dependencies between them, by declaration and by namespace.
 *
 * @internal
 */
final readonly class Architecture
{
    /**
     * @param list<SymbolCoupling> $nodes
     * @param list<Dependency> $edges
     * @param list<list<string>> $cycles
     * @param list<string> $ambiguous The names that more than one declaration has, which are no node
     */
    public function __construct(
        public array $nodes,
        public array $edges,
        public array $cycles,
        public array $ambiguous,
        public NamespaceGraph $namespaces,
    ) {}
}
