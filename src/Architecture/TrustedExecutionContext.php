<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Security\ExpectedBuild;

/**
 * Context supplied by the trusted orchestrator, never by the candidate.
 * A fresh run identifier is required for each assessment.
 *
 * @internal
 */
final readonly class TrustedExecutionContext
{
    public function __construct(
        private string $repository,
        private string $revision,
        private string $lockSha256,
        private string $environmentSha256,
        private string $runId,
        private ExpectedBuild $signer,
    ) {}

    public function accepts(ObservationContext $expected, ExpectedBuild $signer): bool
    {
        return $this->isPinned() && $this->matchesSigner($signer)
            && $this->repository === $expected->subject->repository
            && $this->revision === $expected->subject->revision
            && $this->lockSha256 === $expected->subject->lockSha256
            && $this->environmentSha256 === $expected->execution->environmentSha256
            && $this->runId === $expected->execution->runId;
    }

    /** An entry that repeats an empty or malformed pin proves nothing. */
    private function isPinned(): bool
    {
        return '' !== $this->repository && '' !== $this->runId
            && 1 === preg_match('/\\A[a-f0-9]{40}\\z/', $this->revision)
            && 1 === preg_match('/\\A[a-f0-9]{64}\\z/', $this->lockSha256)
            && 1 === preg_match('/\\A[a-f0-9]{64}\\z/', $this->environmentSha256);
    }

    private function matchesSigner(ExpectedBuild $signer): bool
    {
        return $this->signer->repository === $signer->repository
            && $this->signer->revision === $signer->revision
            && $this->signer->ref === $signer->ref
            && $this->signer->workflow === $signer->workflow;
    }
}
