<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A type or one of its members on the API surface: its status, and whether it has a docblock.
 *
 * @internal
 */
final readonly class ApiItem
{
    public function __construct(
        public SymbolKind|MemberKind $kind,
        public string $name,
        public int $line,
        public ApiStatus $status,
        public bool $documented,
    ) {}
}
