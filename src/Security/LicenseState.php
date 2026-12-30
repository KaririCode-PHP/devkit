<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What the license data of a package amounts to. It says nothing about whether a license is acceptable.
 *
 * @internal
 */
enum LicenseState: string
{
    /** Every license the package declares is an SPDX identifier. */
    case Identified = 'identified';
    /** The package declares something that is no SPDX identifier. */
    case Unidentified = 'unidentified';
    /** The package declares no license. */
    case Missing = 'missing';
}
