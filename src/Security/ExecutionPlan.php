<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What one security run executes: the provider adapters, the directory they run in and the environment
 * each process gets. SecurityOrchestrator checks the plan before anything runs.
 *
 * @internal
 */
final readonly class ExecutionPlan
{
    /**
     * @param list<SecurityProviderAdapter> $adapters Independently trusted adapters
     * @param array<string, string> $environment Explicit owner-supplied environment; never inherited
     */
    public function __construct(
        public string $directory,
        public array $adapters,
        public array $environment = [],
    ) {}
}
