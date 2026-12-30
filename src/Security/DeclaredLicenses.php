<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * The licenses a package declares, as its SBOM repeats them.
 *
 * @internal
 */
final readonly class DeclaredLicenses
{
    /**
     * @param list<string> $identified SPDX identifiers
     * @param list<string> $unidentified Any other license text
     */
    public function __construct(
        public array $identified,
        public array $unidentified,
    ) {}

    public function state(): LicenseState
    {
        return match (true) {
            [] !== $this->unidentified => LicenseState::Unidentified,
            [] === $this->identified => LicenseState::Missing,
            default => LicenseState::Identified,
        };
    }
}
