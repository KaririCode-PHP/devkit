<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What a knowledge export says that it was built from: the package, and the digest of each source by its path.
 *
 * @internal
 */
final readonly class ExportedInventory
{
    /** @param array<string, string> $sources */
    public function __construct(
        public string $package,
        public array $sources,
    ) {}
}
