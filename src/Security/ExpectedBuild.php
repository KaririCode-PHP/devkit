<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * The build an artifact has to come from: the repository, the revision, the ref and the workflow file.
 *
 * @internal
 */
final readonly class ExpectedBuild
{
    public function __construct(
        public string $repository,
        public string $revision,
        public string $ref,
        public string $workflow,
    ) {}
}
