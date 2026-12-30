<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The digest that a document states for a file.
 *
 * @internal
 */
final readonly class FileDigest
{
    public function __construct(
        public string $path,
        public string $sha256,
    ) {}
}
