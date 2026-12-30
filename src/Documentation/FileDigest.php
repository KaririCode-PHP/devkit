<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * The digest that a document states for a file.
 *
 * @internal
 */
final readonly class FileDigest
{
    public function __construct(
        public string $path,
        public Sha256 $sha256,
    ) {}
}
