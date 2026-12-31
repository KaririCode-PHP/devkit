<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * How a declaration comes to have a member: it declares it, inherits it or takes it from a trait.
 *
 * @internal
 */
enum Origin: string
{
    case Declared = 'declared';
    case Inherited = 'inherited';
    case Trait = 'trait';
}
