<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What scan evidence says about a release.
 *
 * @internal
 */
final readonly class EvidenceJudgment
{
    /** @param VerifiedEvidence|null $evidence Null unless the evidence verified */
    public function __construct(
        public ReleaseReason $reason,
        public ?VerifiedEvidence $evidence = null,
    ) {}
}
