<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The named PHP declarations of a project, and for each of them, in the same order, its hierarchy, the
 * methods and members it has, and its API surface.
 *
 * @internal
 */
final readonly class Declarations
{
    /**
     * @param list<Symbol> $symbols
     * @param list<Hierarchy> $hierarchies
     * @param list<MethodComposition> $methodCompositions
     * @param list<MemberComposition> $memberCompositions
     * @param list<ApiSurface> $apiSurfaces
     */
    public function __construct(
        public array $symbols,
        public array $hierarchies,
        public array $methodCompositions,
        public array $memberCompositions,
        public array $apiSurfaces,
    ) {}
}
