<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityPolicy;

/**
 * The two documents the owner of a project holds a security scan to, both admitted by their SHA-256.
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
