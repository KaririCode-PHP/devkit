<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Resolves the Composer binary path from the environment.
 *
 * Searches in order:
 *   1. `COMPOSER_BINARY` environment variable (explicit override)
 *   2. `composer` on PATH, searched without a shell (ExecutableSearch)
 *   3. Common installation paths (`/usr/local/bin/composer`, `/usr/bin/composer`)
 *   4. Composer PHAR in `HOME/.composer/composer`
 *   5. Fallback literal `composer` (assumes it is on the PATH at runtime)
 *
 * Extracted from `Devkit` as a standalone service to honour SRP.
 *
 * @internal
 *
 * @since 1.0.0
 */
final readonly class ComposerResolver
{
    private const array GLOBAL_PATHS = [
        '/usr/local/bin/composer',
        '/usr/bin/composer',
    ];

    /** @param list<string> $globalPaths Ordered system installation candidates. */
    public function __construct(private array $globalPaths = self::GLOBAL_PATHS) {}

    /**
     * Return the absolute path to a usable Composer binary.
     *
     * Returns a single path string (never a shell fragment) so callers
     * can safely pass it as the first element of a `proc_open` command array.
     */
    public function resolve(): string
    {
        // 1. Explicit environment override, then 2. PATH lookup
        $found = self::configured() ?? ExecutableSearch::onPath('composer');

        if (null !== $found) {
            return $found;
        }

        // 3. Known global install locations
        foreach ($this->globalPaths as $candidate) {
            if (self::usable($candidate)) {
                return $candidate;
            }
        }

        // 4. User-level Composer PHAR, then 5. assume PATH fallback — let the OS fail with a clear error
        return $this->userPhar() ?? 'composer';
    }

    /** The Composer that `COMPOSER_BINARY` names, when it is executable. */
    public static function configured(): ?string
    {
        $path = getenv('COMPOSER_BINARY');

        return \is_string($path) && '' !== $path && self::usable($path) ? $path : null;
    }

    /** The user-level Composer PHAR, when it is executable. */
    private function userPhar(): ?string
    {
        $home = getenv('HOME');

        if (! \is_string($home) || '' === $home) {
            return null;
        }

        $userPhar = $home . '/.composer/composer';

        return self::usable($userPhar) ? $userPhar : null;
    }

    private static function usable(string $path): bool
    {
        return is_file($path) && is_executable($path);
    }
}
