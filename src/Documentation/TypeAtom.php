<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * One name of a native type as the source writes it, and the type it resolves to, if it does.
 *
 * @internal
 */
final readonly class TypeAtom
{
    public function __construct(
        public string $raw,
        public TypeAtomKind $kind,
        public ?string $target,
    ) {}

    /** The atom inside a resolved type: a full name from the root namespace, or the source text of an unresolved one. */
    public function expression(): string
    {
        return match (true) {
            null === $this->target => $this->raw,
            TypeAtomKind::Builtin === $this->kind => $this->target,
            default => '\\' . $this->target,
        };
    }
}
