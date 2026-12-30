<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * The scan evidence a dependency review takes its findings from, and the source that evidence declares.
 *
 * @internal
 */
final readonly class ReviewedEvidence
{
    /** @param bool $dirty Whether the source had uncommitted changes */
    public function __construct(
        public Sha256 $sha256,
        public GitRevision $revision,
        public bool $dirty,
    ) {}
}
