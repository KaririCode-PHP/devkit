<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

final readonly class PolicyIdentity
{
    public function __construct(
        public string $repository,
        public string $candidateCommit,
        public string $specificationRevision,
    ) {}
}
