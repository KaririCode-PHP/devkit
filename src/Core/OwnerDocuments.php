<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityPolicy;

/**
 * Holds the configuration and the policy that the owner of a project sets for a security scan, both admitted by their
 * SHA-256.
 *
 * @internal
 */
final readonly class OwnerDocuments
{
    public function __construct(
        public SecurityConfiguration $configuration,
        public SecurityPolicy $policy,
    ) {}
}
