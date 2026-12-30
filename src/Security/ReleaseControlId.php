<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Names the controls that decide the admission of a release, in the order the reports list them.
 *
 * @internal
 */
enum ReleaseControlId: string
{
    case ArtifactIntegrity = 'artifact-integrity';
    case Provenance = 'provenance';
    case SecurityScan = 'security-scan';
    case DependencyInventory = 'dependency-inventory';
    case LicenseReview = 'license-review';
}
