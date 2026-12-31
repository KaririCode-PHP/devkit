<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Why the properties, constants and enum cases that a declaration has are not all known.
 *
 * @internal
 */
enum MemberCompositionProblem: string
{
    case CycleOrAmbiguous = 'cycle-or-ambiguous';
    case TraitOrInterfaceMembers = 'trait-or-interface-members-unresolved';
    case UnresolvedParent = 'parent-unresolved';
}
