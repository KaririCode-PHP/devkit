<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Security\ConfiguredProvider;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityPolicy;

/**
 * Holds what `security:scan` may do once the owner configuration and policy are admitted: run the providers that are
 * not left out, and judge what they find by this policy.
 *
 * @internal
 */
final readonly class AdmittedSourceScan
{
    /** @param array<string, string> $omitted Why each provider that does not run is left out, by provider id */
    public function __construct(
        public SecurityConfiguration $configuration,
        public SecurityPolicy $policy,
        public array $omitted,
    ) {}

    /** @return array<string, ConfiguredProvider> The providers that run, by provider id, in the order of the configuration */
    public function providers(): array
    {
        return array_diff_key($this->configuration->providers, $this->omitted);
    }
}
