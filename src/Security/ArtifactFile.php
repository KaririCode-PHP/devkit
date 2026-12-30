<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * The file of a release artifact as it was read: its canonical path, its digest and its size.
 *
 * @internal
 */
final readonly class ArtifactFile
{
    public function __construct(
        public string $path,
        public string $sha256,
        public int $bytes,
    ) {}
}
