<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A method that a type declares, with its signature, parameter list and return type as the source writes them.
 *
 * @internal
 */
final readonly class Method
{
    /** @param list<Parameter> $parameters */
    public function __construct(
        public string $name,
        public int $line,
        public string $signature,
        public string $parameterList,
        public array $parameters,
        public ?string $returnType,
        public bool $returnsByReference,
        public DeclarationPrefix $prefix,
    ) {}
}
