<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Identifies a file an observation rests on, by name and SHA-256. The caller holds its bytes.
 *
 * @internal
 */
final readonly class ObservedArtifact
{
    /** @param non-empty-string $name */
    public function __construct(
        public string $name,
        public Sha256 $sha256,
    ) {}
}
