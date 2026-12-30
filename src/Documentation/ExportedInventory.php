<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\PackageName;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * What a knowledge export says that it was built from: the package, and the digest of each source by its path.
 *
 * @internal
 */
final readonly class ExportedInventory
{
    /** @param array<string, Sha256> $sources */
    public function __construct(
        public PackageName $package,
        public array $sources,
    ) {}
}
