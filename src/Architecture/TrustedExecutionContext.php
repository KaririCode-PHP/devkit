<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Context supplied by the trusted orchestrator, never by the candidate.
 * A fresh run identifier is required for each assessment.
 *
 * @internal
 */
final readonly class TrustedExecutionContext
{
    /**
     * @param array{repository: string, revision: string, ref: string, workflow: string} $signer
     */
    public function __construct(
        private string $repository,
        private string $revision,
        private string $lockSha256,
        private string $environmentSha256,
        private string $runId,
        private array $signer,
    ) {}

    /**
     * @param array<string, mixed> $expected
     * @param array{repository: string, revision: string, ref: string, workflow: string} $signer
     */
    public function accepts(array $expected, array $signer): bool
    {
        ksort($signer);
        $trustedSigner = $this->signer;
        ksort($trustedSigner);

        return '' !== $this->repository && '' !== $this->runId
            && 1 === preg_match('/\\A[a-f0-9]{40}\\z/', $this->revision)
            && 1 === preg_match('/\\A[a-f0-9]{64}\\z/', $this->lockSha256)
            && 1 === preg_match('/\\A[a-f0-9]{64}\\z/', $this->environmentSha256)
            && $trustedSigner === $signer
            && $this->matchesSubject($expected['subject'] ?? null)
            && $this->matchesExecution($expected['execution'] ?? null);
    }

    private function matchesSubject(mixed $subject): bool
    {
        return \is_array($subject)
            && $this->repository === ($subject['repository'] ?? null)
            && $this->revision === ($subject['revision'] ?? null)
            && $this->lockSha256 === ($subject['lockSha256'] ?? null);
    }

    private function matchesExecution(mixed $execution): bool
    {
        return \is_array($execution)
            && $this->environmentSha256 === ($execution['environmentSha256'] ?? null)
            && $this->runId === ($execution['runId'] ?? null);
    }
}
