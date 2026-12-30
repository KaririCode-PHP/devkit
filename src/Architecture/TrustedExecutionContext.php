<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Security\ExpectedBuild;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Holds what the orchestrator pinned for an assessment, and says whether the context of an observation is that one. The
 * pins come from the trusted orchestrator, never from the candidate, and each assessment needs a run of its own. No
 * observation names an empty repository or an empty run, so an empty pin would admit nothing.
 *
 * @internal
 */
final readonly class TrustedExecutionContext
{
    /**
     * @param non-empty-string $repository
     * @param non-empty-string $runId
     */
    public function __construct(
        private string $repository,
        private GitRevision $revision,
        private Sha256 $lockSha256,
        private Sha256 $environmentSha256,
        private string $runId,
        private ExpectedBuild $signer,
    ) {}

    public function accepts(ObservationContext $expected, ExpectedBuild $signer): bool
    {
        return $this->matchesSigner($signer)
            && $this->repository === $expected->subject->repository
            && $this->revision->equals($expected->subject->revision)
            && $this->lockSha256->equals($expected->subject->lockSha256)
            && $this->environmentSha256->equals($expected->execution->environmentSha256)
            && $this->runId === $expected->execution->runId;
    }

    private function matchesSigner(ExpectedBuild $signer): bool
    {
        return $this->signer->repository === $signer->repository
            && $this->signer->revision === $signer->revision
            && $this->signer->ref === $signer->ref
            && $this->signer->workflow === $signer->workflow;
    }
}
