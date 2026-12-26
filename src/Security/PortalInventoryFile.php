<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

final readonly class PortalInventoryFile
{
    public function __construct(
        public string $path,
        public string $sha256,
        public int $bytes,
        public string $mode,
        public bool $content,
    ) {}
}
