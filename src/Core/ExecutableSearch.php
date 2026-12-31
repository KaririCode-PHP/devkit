<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use const PATH_SEPARATOR;

/**
 * Finds an executable on `PATH` without starting a shell.
 *
 * The directories of `PATH` are searched in order, as `command -v` searches them. An empty or relative
 * entry is skipped: it names a directory relative to where kcode was started, usually the project, and a
 * file of the project must not run in place of a tool (ADR-023).
 *
 * @internal
 */
final class ExecutableSearch
{
    /** The first executable file of that name in an absolute directory of `PATH`; null when there is none. */
    public static function onPath(string $name): ?string
    {
        $path = getenv('PATH');
        if (! \is_string($path) || '' === $name || str_contains($name, '/')) {
            return null;
        }

        foreach (explode(PATH_SEPARATOR, $path) as $directory) {
            if (! str_starts_with($directory, '/')) {
                continue;
            }
            $candidate = rtrim($directory, '/') . '/' . $name;
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
