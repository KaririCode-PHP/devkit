<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A declaration of one of the federated components.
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
