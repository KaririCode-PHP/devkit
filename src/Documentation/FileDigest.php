<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * A file that a document names, with the digest that it states for it.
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
