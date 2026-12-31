<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Identifies the component an observation is about: its source, its locked dependencies and the catalog that names the
 * requirement.
 *
 * @internal
 */
final readonly class ObservationSubject
{
    /** @param non-empty-string $repository */
    public function __construct(
        public string $repository,
        public GitRevision $revision,
        public Sha256 $catalogSha256,
        public Sha256 $lockSha256,
    ) {}

    public function equals(self $other): bool
    {
        return $this->repository === $other->repository
            && $this->revision->equals($other->revision)
            && $this->catalogSha256->equals($other->catalogSha256)
            && $this->lockSha256->equals($other->lockSha256);
    }
}
