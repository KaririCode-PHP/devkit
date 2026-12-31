<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\ValueObject\GitRevision;

/**
 * Names the build an artifact has to come from, by the repository, the revision, the ref and the workflow file. The caller
 * chooses it apart from the artifact and its attestation.
 *
 * @internal
 */
final readonly class ExpectedBuild
{
    public function __construct(
        public string $repository,
        public GitRevision $revision,
        public string $ref,
        public string $workflow,
    ) {}

    public function equals(self $other): bool
    {
        return $this->repository === $other->repository && $this->revision->equals($other->revision) && $this->ref === $other->ref && $this->workflow === $other->workflow;
    }
}
