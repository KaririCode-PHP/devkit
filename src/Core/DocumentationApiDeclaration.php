<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\DeclarationPrefix;
use KaririCode\Devkit\Documentation\MemberKind;
use KaririCode\Devkit\Documentation\SymbolKind;

/**
 * A declaration on the API surface: its kind, name and line, and what comes before it.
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
