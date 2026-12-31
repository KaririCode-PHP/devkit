<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\SymbolIndex;

/**
 * What a walk through the parents and traits of a PHP type needs at each step: the declarations of the project, and by
 * lower-case name the ones it is inside of, which a cycle would enter again.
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
