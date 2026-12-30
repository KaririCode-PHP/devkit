<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * How a member comes to the declaration that has it.
 *
 * @internal
 */
enum Origin: string
{
    case Declared = 'declared';
    case Inherited = 'inherited';
    case Trait = 'trait';
}
