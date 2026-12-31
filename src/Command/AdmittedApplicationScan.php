<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Security\LoopbackTarget;
use KaririCode\Devkit\Security\SecurityPolicy;

/**
 * Holds what `security:dast` may do once the owner policy, the target and its authorization are admitted: attack this
 * one application, and judge what is found by this policy.
 *
 * @internal
 */
final readonly class AdmittedApplicationScan
{
    public function __construct(
        public SecurityPolicy $policy,
        public LoopbackTarget $target,
    ) {}
}
