<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * The GitHub CLI that checks the attestations, and the SHA-256 it is admitted by.
 *
 * @internal
 */
final readonly class PinnedVerifier
{
    public function __construct(
        public string $path,
        public string $sha256,
    ) {}
}
