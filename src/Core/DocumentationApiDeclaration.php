<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\DeclarationPrefix;
use KaririCode\Devkit\Documentation\MemberKind;
use KaririCode\Devkit\Documentation\SymbolKind;

/**
 * A type or one of its members while its place on the API surface is decided: its kind, name and line, and what the
 * source writes before it.
 *
 * @internal
 */
final readonly class DocumentationApiDeclaration
{
    public function __construct(
        public SymbolKind|MemberKind $kind,
        public string $name,
        public int $line,
        public DeclarationPrefix $prefix,
    ) {}
}
