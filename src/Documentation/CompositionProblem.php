<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Why the sources alone do not tell what a declaration inherits or composes.
 *
 * @internal
 */
enum CompositionProblem: string
{
    case OutsideInventory = 'outside-inventory';
    case Ambiguous = 'ambiguous';
    case KindMismatch = 'kind-mismatch';
    case Cycle = 'cycle';
    case FinalParentOverride = 'final-parent-override';
    case ReducedParentVisibility = 'reduced-parent-visibility';
    case ChangedParentStatic = 'changed-parent-static';
    case MultipleInterfaceDeclarations = 'multiple-interface-declarations';
    case AbstractTraitParentInteraction = 'abstract-trait-parent-interaction';
    case TraitMethodCollision = 'trait-method-collision';
    case TraitAdaptationUnsupported = 'trait-adaptation-unsupported';
    case TraitPrecedenceUnresolved = 'trait-precedence-unresolved';
    case TraitAliasUnresolved = 'trait-alias-unresolved';
}
