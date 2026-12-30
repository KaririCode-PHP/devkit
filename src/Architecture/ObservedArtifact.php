<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * A file an observation rests on, by name and SHA-256. The caller holds its bytes.
 *
 * @internal
 */
final readonly class ObservedArtifact
{
    public function __construct(
        public string $name,
        public string $sha256,
    ) {}
}
