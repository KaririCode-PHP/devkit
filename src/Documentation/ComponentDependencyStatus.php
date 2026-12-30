<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Where a reference that leaves the inventory of its component leads to among the federated ones: nowhere, to
 * more than one declaration, or to the only one, in the same component or in another.
 *
 * @internal
 */
enum ComponentDependencyStatus: string
{
    case Unresolved = 'unresolved';
    case Ambiguous = 'ambiguous';
    case SameComponent = 'same-component';
    case CrossComponent = 'cross-component';
}
