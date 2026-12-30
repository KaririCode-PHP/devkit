<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A named class, interface, trait or enum as its source declares it, read without loading it.
 *
 * @internal
 */
final readonly class Symbol
{
    /**
     * @param list<Method> $methods
     * @param list<Member> $members
     * @param Relationships $relationships The relationships by the names of the source
     * @param Relationships $resolved The same relationships by full names
     */
    public function __construct(
        public string $name,
        public SymbolKind $kind,
        public Source $source,
        public int $line,
        public DeclarationPrefix $prefix,
        public array $methods,
        public array $members,
        public Relationships $relationships,
        public Relationships $resolved,
        public NamespaceContext $context,
        public TypeResolutions $types,
    ) {}

    /** Whether the type cannot be instantiated for what it leaves undone: an interface, or an abstract class. */
    public function isAbstract(): bool
    {
        return SymbolKind::Interface === $this->kind || $this->prefix->has(Modifier::Abstract);
    }
}
