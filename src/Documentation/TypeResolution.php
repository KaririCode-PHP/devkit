<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A native type with full names, the names it is made of, and whether every one of them was resolved.
 *
 * @internal
 */
final readonly class TypeResolution
{
    /** @param list<TypeAtom> $atoms */
    public function __construct(
        public string $expression,
        public array $atoms,
        public bool $complete,
    ) {}
}
