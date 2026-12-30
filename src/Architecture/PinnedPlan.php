<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * The policy and the catalog of an assessment as the orchestrator read them, and the digest it holds the policy to.
 *
 * @internal
 */
final readonly class PinnedPlan
{
    public function __construct(
        public string $policyBytes,
        public string $policyDigest,
        public string $catalogBytes,
    ) {}
}
