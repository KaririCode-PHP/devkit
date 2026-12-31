<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A `use` statement in the body of a type: the traits it names, its line and its adaptation block, if any.
 *
 * @internal
 */
final readonly class TraitUse
{
    /** @param list<string> $names */
    public function __construct(
        public array $names,
        public int $line,
        public ?string $adaptations,
    ) {}
}
