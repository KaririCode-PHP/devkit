<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * One end of a traceability link: a file with its role, or a declaration with its kind and line, and the
 * digest of the source that holds it.
 *
 * @internal
 */
final readonly class Endpoint
{
    public EndpointKind $kind;

    public function __construct(
        public string $id,
        public string $path,
        public ?int $line,
        public Sha256 $sha256,
        public SourceRole|SymbolKind $role,
    ) {
        $this->kind = $role instanceof SymbolKind ? EndpointKind::Symbol : EndpointKind::File;
    }

    public static function ofSource(Source $source): self
    {
        return new self($source->path, $source->path, null, $source->sha256, $source->role);
    }

    public static function ofSymbol(Symbol $symbol): self
    {
        return new self($symbol->name, $symbol->source->path, $symbol->line, $symbol->source->sha256, $symbol->kind);
    }

    public function equals(self $other): bool
    {
        return $this->id === $other->id
            && $this->path === $other->path
            && $this->line === $other->line
            && $this->role === $other->role
            && $this->sha256->equals($other->sha256);
    }
}
