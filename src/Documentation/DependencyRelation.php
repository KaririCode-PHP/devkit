<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * How a declaration depends on another one: by what it is, or by a type that one of its members declares.
 *
 * @internal
 */
enum DependencyRelation: string
{
    case Extends = 'extends';
    case Implements = 'implements';
    case TraitUse = 'trait-use';
    case ReturnType = 'return-type';
    case ParameterType = 'parameter-type';
    case PropertyType = 'property-type';
    case ConstantType = 'constant-type';
}
