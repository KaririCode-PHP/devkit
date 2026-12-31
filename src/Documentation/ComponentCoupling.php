<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\PackageName;

/**
 * How many of the federated components refer to one of them, and to how many it refers.
 *
 * @internal
 */
final readonly class ComponentCoupling
{
    public function __construct(
        public PackageName $package,
        public int $incoming,
        public int $outgoing,
    ) {}
}
