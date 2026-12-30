<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The resolved types of the methods and of the other members of a declaration, each by position. An
 * undeclared type is null.
 *
 * @internal
 */
final readonly class TypeResolutions
{
    /**
     * @param list<MethodTypes> $methods
     * @param list<TypeResolution|null> $members
     */
    public function __construct(
        public array $methods = [],
        public array $members = [],
    ) {}
}
