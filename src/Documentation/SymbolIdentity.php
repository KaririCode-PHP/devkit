<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A declaration as a knowledge export identifies it: its name, where it is, and the digest of that file.
 *
 * @internal
 */
final readonly class SymbolIdentity
{
    public function __construct(
        public string $name,
        public string $path,
        public string $sha256,
        public int $line,
    ) {}
}
