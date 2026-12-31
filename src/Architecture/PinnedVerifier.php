<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Identifies the GitHub CLI that checks the attestations: where it is, and the SHA-256 it is admitted by.
 *
 * @internal
 */
final readonly class PinnedVerifier
{
    public function __construct(
        public string $path,
        public Sha256 $sha256,
    ) {}
}
