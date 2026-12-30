<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * A file the documentation is built from, identified by its path in the project and the digest of its bytes.
 *
 * @internal
 */
final readonly class Source
{
    public function __construct(
        public string $path,
        public SourceRole $role,
        public Sha256 $sha256,
    ) {}

    /** The folder of the project that holds the file; null for a file of the project's root. */
    public function folder(): ?SourceFolder
    {
        return SourceFolder::ofPath($this->path);
    }

    public function isMarkdown(): bool
    {
        return 'md' === $this->extension();
    }

    public function isPhp(): bool
    {
        return 'php' === $this->extension();
    }

    /** Whether the bytes are the ones the inventory hashed. */
    public function matches(string $bytes): bool
    {
        return $this->sha256->matches($bytes);
    }

    private function extension(): string
    {
        return strtolower(pathinfo($this->path, PATHINFO_EXTENSION));
    }
}
