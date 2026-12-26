<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

final readonly class PortalArtifactFile
{
    public function __construct(
        public string $path,
        public string $sha256,
        public int $bytes,
    ) {}
}
