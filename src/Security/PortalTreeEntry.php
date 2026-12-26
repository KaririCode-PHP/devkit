<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

final readonly class PortalTreeEntry
{
    public function __construct(
        public string $path,
        public string $mode,
        public string $oid,
    ) {}

    public function isDirectory(): bool
    {
        return '040000' === $this->mode;
    }
}
