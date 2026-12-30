<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Who may use a member, from everyone to its own declaration only.
 *
 * @internal
 */
enum Visibility: string
{
    case Public = 'public';
    case Protected = 'protected';
    case Private = 'private';

    /** Whether fewer callers see this visibility than the other one. */
    public function isNarrowerThan(self $other): bool
    {
        return match ($this) {
            self::Public => false,
            self::Protected => self::Public === $other,
            self::Private => self::Private !== $other,
        };
    }
}
