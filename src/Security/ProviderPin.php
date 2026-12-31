<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * The executable of a provider, the SHA-256 it is admitted by before each run, and the budget of each run.
 * PinnedProviderExecutor checks the pin when it is asked to run.
 *
 * @internal
 */
final readonly class ProviderPin
{
    public function __construct(
        public string $path,
        public Sha256 $sha256,
        public ExecutionBudget $budget,
    ) {}
}
