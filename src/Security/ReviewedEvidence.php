<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * The scan evidence a dependency review takes its findings from, and the source that evidence declares.
 *
 * @internal
 */
final readonly class ReviewedEvidence
{
    /** @param bool $dirty Whether the source had uncommitted changes */
    public function __construct(
        public string $sha256,
        public string $revision,
        public bool $dirty,
    ) {}
}
