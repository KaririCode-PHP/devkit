<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Security\PackageVersion;

/**
 * Reads which version the lock of the toolchain resolves for each package its manifest requires.
 *
 * @internal
 */
final class LockedToolsReader
{
    /** The largest composer.lock of a toolchain that is read: 16 MiB. */
    public const int MAX_LOCK_BYTES = 16_777_216;

    /** The largest composer.json of a toolchain that is read: 1 MiB. */
    public const int MAX_MANIFEST_BYTES = 1_048_576;

    private const string NAME = '~\A[a-z0-9][a-z0-9_.-]{0,99}/[a-z0-9][a-z0-9_.-]{0,99}\z~';
    private const string VERSION = '/\A[A-Za-z0-9][A-Za-z0-9.+_-]{0,63}\z/';

    /**
     * @param array<array-key, mixed> $lock     The decoded composer.lock
     * @param array<array-key, mixed> $manifest The decoded composer.json
     *
     * @return list<PackageVersion> By name; a package whose name or version is not in its format is left out
     */
    public static function read(array $lock, array $manifest): array
    {
        $required = Decoded::array($manifest['require'] ?? null) ?? [];
        $packages = [];
        foreach ([...Decoded::arrays($lock['packages'] ?? null), ...Decoded::arrays($lock['packages-dev'] ?? null)] as $entry) {
            $package = self::package($entry);
            if ($package instanceof PackageVersion && isset($required[$package->name])) {
                $packages[$package->name] = $package;
            }
        }
        ksort($packages, SORT_STRING);

        return array_values($packages);
    }

    /** @param array<array-key, mixed> $entry */
    private static function package(array $entry): ?PackageVersion
    {
        $name = Decoded::string($entry['name'] ?? null) ?? '';
        $version = Decoded::string($entry['version'] ?? null) ?? '';

        return 1 === preg_match(self::NAME, $name) && 1 === preg_match(self::VERSION, $version) ? new PackageVersion($name, $version) : null;
    }
}
