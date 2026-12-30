<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * What a method composition can resolve: the inventoried declarations by lower-case name, and the
 * declarations it is composing, which a cycle would enter again.
 *
 * @internal
 *
 * @phpstan-import-type Node from DocumentationMethodComposition
 */
final readonly class DocumentationCompositionScope
{
    /**
     * @param array<string, list<Node>> $index
     * @param array<string, true> $active
     */
    public function __construct(
        public array $index,
        public array $active = [],
    ) {}

    /** The same scope while it composes one more declaration. */
    public function enter(string $key): self
    {
        return new self($this->index, [...$this->active, $key => true]);
    }
}
