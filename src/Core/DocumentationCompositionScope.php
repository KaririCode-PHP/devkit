<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\SymbolIndex;

/**
 * What a composition can resolve: the inventoried declarations, and by lower-case name the declarations it
 * is composing, which a cycle would enter again.
 *
 * @internal
 */
final readonly class DocumentationCompositionScope
{
    /** @param array<string, true> $active */
    public function __construct(
        public SymbolIndex $index,
        public array $active = [],
    ) {}

    /** The same scope while it composes one more declaration. */
    public function enter(string $key): self
    {
        return new self($this->index, [...$this->active, $key => true]);
    }
}
