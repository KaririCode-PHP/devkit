<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A declared parameter, with its type and default as the source writes them.
 *
 * @internal
 */
final readonly class Parameter
{
    /**
     * @param list<Modifier> $modifiers
     * @param list<string> $attributes
     */
    public function __construct(
        public string $name,
        public int $position,
        public int $line,
        public ?string $type,
        public bool $byReference = false,
        public bool $variadic = false,
        public ?string $default = null,
        public array $modifiers = [],
        public array $attributes = [],
    ) {}
}
