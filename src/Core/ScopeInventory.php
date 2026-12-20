<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use InvalidArgumentException;

final class ScopeInventory
{
    /**
     * Input must be the NUL-delimited output of git ls-tree -r --name-only -z
     * for the independently selected candidate commit, not working-tree files.
     *
     * @return list<string>
     */
    public static function fromTrackedPaths(string $paths): array
    {
        if ('' === $paths || ! str_ends_with($paths, "\0")) {
            throw new InvalidArgumentException('Missing or truncated tracked inventory');
        }

        $scopes = [];
        foreach (explode("\0", substr($paths, 0, -1)) as $path) {
            if ('composer.lock' !== basename($path)) {
                continue;
            }

            $scope = dirname($path);
            if (! preg_match('~^(\\.|[A-Za-z0-9_-][A-Za-z0-9_.-]*(/[A-Za-z0-9_-][A-Za-z0-9_.-]*)*)$~D', $scope)
                || isset($scopes[$scope])
            ) {
                throw new InvalidArgumentException('Invalid or duplicate tracked scope');
            }

            $scopes[$scope] = true;
        }

        if ([] === $scopes) {
            throw new InvalidArgumentException('No tracked Composer scopes');
        }

        $result = array_map(strval(...), array_keys($scopes));
        sort($result, SORT_STRING);

        return $result;
    }
}
