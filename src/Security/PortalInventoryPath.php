<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/** A portable, unambiguous repository or artifact inventory key. */
final readonly class PortalInventoryPath
{
    public static function isValid(string $path): bool
    {
        return \strlen($path) <= 4096 && 1 === preg_match('//u', $path)
            && 0 === preg_match('/[\x00-\x1f\x7f\\\\]/', $path)
            && [] === array_intersect(['', '.', '..', '.git'], explode('/', $path));
    }
}
