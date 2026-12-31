<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * A package of the inventory, with the findings of the audit of each lock that holds it.
 *
 * @internal
 */
final readonly class ReviewedPackage
{
    /** @param list<PackageFinding> $findings */
    public function __construct(
        public InventoriedPackage $package,
        public array $findings,
    ) {}
}
