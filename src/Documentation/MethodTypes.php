<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The resolved types of a method: its return type and, by position, those of its parameters. An undeclared
 * type is null.
 *
 * @internal
 */
final readonly class MethodTypes
{
    /** @param list<TypeResolution|null> $parameters */
    public function __construct(
        public ?TypeResolution $return,
        public array $parameters,
    ) {}
}
