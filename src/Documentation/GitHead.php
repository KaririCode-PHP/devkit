<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The commit a repository has checked out, and the format of its object names.
 *
 * @internal
 */
final readonly class GitHead
{
    public function __construct(
        public string $revision,
        public ObjectFormat $format,
    ) {}
}
