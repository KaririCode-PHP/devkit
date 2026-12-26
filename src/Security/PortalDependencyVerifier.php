<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\DocumentationProvenanceException;
use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;

/** Executes a protected dependency verification plan; does not enroll a host or admit a release. */
final readonly class PortalDependencyVerifier
{
    public function __construct(
        private PortalDependencyPlan $plan,
        private string $expectedPlanDigest,
        private PortalScopeVerifier $scopeVerifier = new PortalScopeVerifier(),
        private PinnedProviderExecutor $executor = new PinnedProviderExecutor(),
    ) {}

    /**
     * @param array<string, string> $tools
     * @param array<string, string> $environment
     */
    public function verify(PortalScope $scope, PortalEvidenceContext $context, array $tools, array $environment): string
    {
        $digest = $this->plan->digest($context, $tools, $environment);
        if (! hash_equals($this->expectedPlanDigest, $digest) || $this->plan->budget->outputBytes > 8_388_608
            || file_exists($this->plan->evidenceDirectory) || is_link($this->plan->evidenceDirectory)) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }
        $this->plan->verifyInputs($scope);
        $this->scopeVerifier->verifySource($scope, $context, $tools);
        $pin = new ProviderPin($tools[$this->plan->verifier], $context->registry->verifierDigest('dependencies', $this->plan->verifier), $this->plan->budget);
        $result = $this->executor->execute($pin, [$this->plan->driver, $this->plan->configuration, $this->plan->configurationDigest, $this->plan->evidenceDirectory], $scope->root, $environment);
        if (! $result instanceof BoundedResult || ExecutionOutcome::Completed !== $result->outcome || 0 !== $result->exitCode) {
            throw DocumentationProvenanceException::dependencyVerificationFailed($this->plan->verifier);
        }
        $this->plan->verifyInputs($scope);
        $this->scopeVerifier->verifyTools($scope, $tools);
        $context->source->verifyAfterBuild($scope, $tools['git']);
        PortalDependencyReport::verify($result->stdout, $this->plan, $scope);

        return json_encode([
            'schema_version' => '1.0',
            'control' => 'dependencies',
            'context_digest' => $context->digest,
            'plan_digest' => $digest,
            'exit_code' => $result->exitCode,
            'stdout_base64' => base64_encode($result->stdout),
            'stderr_base64' => base64_encode($result->stderr),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
