<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\PackageName;

/**
 * A reference that leaves the inventory of its component, and the declaration of the federation it leads to.
 *
 * @internal
 */
final readonly class ComponentDependency
{
    /** The declaration that has the name, when exactly one has it. */
    public ?ComponentSymbol $target;

    public ComponentDependencyStatus $status;

    /** @param list<ComponentSymbol> $owners Every declaration that has the name the reference leads to */
    public function __construct(
        public PackageName $package,
        public Reference $reference,
        array $owners,
    ) {
        $target = 1 === \count($owners) ? $owners[0] : null;
        $this->target = $target;
        $this->status = match (true) {
            [] === $owners => ComponentDependencyStatus::Unresolved,
            ! $target instanceof ComponentSymbol => ComponentDependencyStatus::Ambiguous,
            $target->package->equals($package) => ComponentDependencyStatus::SameComponent,
            default => ComponentDependencyStatus::CrossComponent,
        };
    }
}
