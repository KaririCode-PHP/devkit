<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Whether the inventory of a project declares what a declaration depends on: once, not at all, or more than
 * once.
 *
 * @internal
 */
enum DependencyStatus: string
{
    case Internal = 'internal';
    case OutsideInventory = 'outside-inventory';
    case Ambiguous = 'ambiguous';

    /** The status of a dependency on a name that so many declarations have. */
    public static function ofDeclarations(int $count): self
    {
        return match ($count) {
            0 => self::OutsideInventory,
            1 => self::Internal,
            default => self::Ambiguous,
        };
    }
}
