<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What a statement of a trait adaptation block does: choose one trait over others, or change a method or
 * give it another name.
 *
 * @internal
 */
enum TraitOperator: string
{
    case InsteadOf = 'insteadof';
    case As = 'as';
}
