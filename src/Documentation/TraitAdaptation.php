<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A statement of a trait adaptation block: the method it adapts and the trait it names for it, if any, both
 * in lower case, the operator, and the words after it.
 *
 * @internal
 */
final readonly class TraitAdaptation
{
    public function __construct(
        public ?string $trait,
        public string $method,
        public TraitOperator $operator,
        public string $operand,
    ) {}
}
