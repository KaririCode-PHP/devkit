<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Whether a release tag names the revision an export was built from; an issue says that it does not.
 *
 * @internal
 */
final readonly class ReleaseReport
{
    /** @param list<string> $issues */
    public function __construct(
        public string $tag,
        public string $revision,
        public array $issues,
    ) {}
}
