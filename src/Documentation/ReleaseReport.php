<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\GitRevision;

/**
 * Whether a release tag names the revision an export was built from; an issue says that it does not.
 *
 * @internal
 */
final readonly class ReleaseReport
{
    /** @param list<string> $issues */
    public function __construct(
        public ReleaseTag $tag,
        public GitRevision $revision,
        public array $issues,
    ) {}
}
