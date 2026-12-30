<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A method as a declaration has it: the method and the type that declare it, and the name, the visibility
 * and the finality that a trait adaptation may change.
 *
 * @internal
 */
final readonly class ComposedMethod
{
    public function __construct(
        public Method $method,
        public Symbol $owner,
        public string $name,
        public Visibility $visibility,
        public bool $final,
        public Origin $origin,
    ) {}

    /** The method as the type that declares it has it. */
    public static function declared(Method $method, Symbol $owner): self
    {
        return new self($method, $owner, $method->name, $method->prefix->visibility(), $method->prefix->has(Modifier::Final), Origin::Declared);
    }

    public function isAbstract(): bool
    {
        return SymbolKind::Interface === $this->owner->kind || $this->method->prefix->has(Modifier::Abstract);
    }

    public function isStatic(): bool
    {
        return $this->method->prefix->has(Modifier::Static);
    }

    /** Whether the other one is the same method under the same name, visibility, finality and origin. */
    public function equals(self $other): bool
    {
        return get_object_vars($this) === get_object_vars($other);
    }

    public function from(Origin $origin): self
    {
        return new self($this->method, $this->owner, $this->name, $this->visibility, $this->final, $origin);
    }

    public function renamed(string $name): self
    {
        return new self($this->method, $this->owner, $name, $this->visibility, $this->final, $this->origin);
    }

    public function adapted(Visibility $visibility, bool $final): self
    {
        return new self($this->method, $this->owner, $this->name, $visibility, $final, $this->origin);
    }
}
