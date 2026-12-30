<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * A declaration on the API surface: its kind, name and line, and its PHPDoc, if any.
 *
 * @internal
 */
final readonly class DocumentationApiDeclaration
{
    public function __construct(
        public string $kind,
        public string $name,
        public int $line,
        public ?string $phpDoc,
    ) {}
}
