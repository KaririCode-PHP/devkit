<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Security\PackageVersion;
use KaririCode\Devkit\ValueObject\PackageName;
use KaririCode\Devkit\ValueObject\ToolVersion;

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

    /** The longest vendor and the longest project of a package that the assurance summary may hold. */
    private const int MAX_NAME_PART = 100;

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
        $package = PackageName::tryFrom(Decoded::string($entry['name'] ?? null) ?? '');
        $version = ToolVersion::tryFrom(Decoded::string($entry['version'] ?? null) ?? '');
        if (! $package instanceof PackageName || ! $version instanceof ToolVersion) {
            return null;
        }

        return max(\strlen($package->vendor), \strlen($package->project)) > self::MAX_NAME_PART ? null : new PackageVersion($package->name, $version->text);
    }
}
