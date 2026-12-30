<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What a scan covered: the revision of the project, the SHA-256 of what was scanned (its source tree, an image
 * or the origin of an application), and whether the working tree had uncommitted changes.
 *
 * @internal
 */
final readonly class ScannedSource
{
    public function __construct(
        public string $revision,
        public string $sha256,
        public bool $dirty,
    ) {}
}
