<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * The artifact whose release is decided, called after its file.
 *
 * @internal
 */
final readonly class ReleaseArtifact
{
    /** @param ArtifactFile|null $file Null when the artifact could not be read */
    public function __construct(
        public string $name,
        public ?ArtifactFile $file,
    ) {}
}
