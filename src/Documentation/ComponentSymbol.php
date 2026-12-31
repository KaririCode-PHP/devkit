<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\PackageName;

/**
 * A declaration of a federation, with the component that declares it.
 *
 * @internal
 */
final readonly class ComponentSymbol
{
    public function __construct(
        public PackageName $package,
        public SymbolIdentity $symbol,
    ) {}
}
