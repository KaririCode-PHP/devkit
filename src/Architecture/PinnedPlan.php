<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Hands an assessment its policy and its catalog as the orchestrator read them, with the digest the policy is held to.
 *
 * @internal
 */
final readonly class PinnedPlan
{
    public function __construct(
        public string $policyBytes,
        public Sha256 $policyDigest,
        public string $catalogBytes,
    ) {}
}
