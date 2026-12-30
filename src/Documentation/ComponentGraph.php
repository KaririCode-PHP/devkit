<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The federated components with the references between them, and the cycles these form.
 *
 * @internal
 */
final readonly class ComponentGraph
{
    /**
     * @param list<ComponentCoupling> $nodes
     * @param list<ReferenceCount> $edges
     * @param list<list<string>> $cycles
     */
    public function __construct(
        public array $nodes,
        public array $edges,
        public array $cycles,
    ) {}
}
