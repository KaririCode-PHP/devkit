<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\GitRevision;

/**
 * The commit a repository has checked out, and the format of its object names.
 *
 * @internal
 */
final readonly class GitHead
{
    public function __construct(
        public GitRevision $revision,
        public ObjectFormat $format,
    ) {}
}
