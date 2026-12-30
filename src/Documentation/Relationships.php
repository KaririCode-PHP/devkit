<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What a type extends, implements and uses, and the scalar type that backs an enum, by the names of the
 * source or by the full names they resolve to.
 *
 * @internal
 */
final readonly class Relationships
{
    /**
     * @param list<string> $extends
     * @param list<string> $implements
     * @param list<TraitUse> $traitUses
     */
    public function __construct(
        public array $extends = [],
        public array $implements = [],
        public array $traitUses = [],
        public ?string $backingType = null,
    ) {}
}
