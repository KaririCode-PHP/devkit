<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What gives a name in the source its full name: the namespace, and the class-like imports by lower-case
 * alias.
 *
 * @internal
 */
final readonly class NamespaceContext
{
    /** @param array<string, string> $imports */
    public function __construct(
        public string $namespace = '',
        public array $imports = [],
    ) {}
}
