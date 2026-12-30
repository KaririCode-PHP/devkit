<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What the source writes before a declaration: its modifiers and attributes in their order, and its docblock.
 *
 * @internal
 */
final readonly class DeclarationPrefix
{
    /**
     * @param list<Modifier> $modifiers
     * @param list<string> $attributes
     */
    public function __construct(
        public array $modifiers = [],
        public array $attributes = [],
        public ?PhpDoc $phpDoc = null,
    ) {}

    public function has(Modifier $modifier): bool
    {
        return \in_array($modifier, $this->modifiers, true);
    }

    /** The visibility the modifiers give, which is public when they name none. */
    public function visibility(): Visibility
    {
        return match (true) {
            $this->has(Modifier::Private) => Visibility::Private,
            $this->has(Modifier::Protected) => Visibility::Protected,
            default => Visibility::Public,
        };
    }

    public function isInternal(): bool
    {
        return $this->phpDoc->internal ?? false;
    }
}
