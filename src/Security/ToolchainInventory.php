<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Whether the SBOM lists the packages of the DevKit toolchain, as `kcode sbom` states it.
 *
 * @internal
 */
enum ToolchainInventory: string
{
    /** The toolchain lock and its manifest were read. */
    case Inventoried = 'inventoried';
    /** Only the lock was read, so a requirement of the manifest that the lock does not satisfy is not known. */
    case WithoutManifest = 'inventoried-without-manifest';
    /** The project has no toolchain lock. */
    case NotInventoried = 'not-inventoried';

    /** The state as a summary prints it. */
    public function label(): string
    {
        return str_replace('-', ' ', $this->value);
    }
}
