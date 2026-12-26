<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\DocumentationProvenanceException;

/**
 * Performs an independently authorized repeat build, not an admission verdict.
 * The host must provide an isolated, exclusive checkout, protected driver and
 * dependencies, verified interpreter/runtime and no credentials. The executor
 * is not a sandbox and does not attest these host prerequisites.
 */
final readonly class PortalBuildVerifier
{
    public function __construct(
        private PortalBuildPlan $plan,
        private string $expectedPlanDigest,
        private PortalScopeVerifier $scopeVerifier = new PortalScopeVerifier(),
        private PinnedProviderExecutor $executor = new PinnedProviderExecutor(),
    ) {}

    /** @param array<string, string> $tools Independently supplied authorized executable paths */
    public function verify(PortalScope $scope, PortalEvidenceContext $context, array $tools): string
    {
        $digest = $this->plan->authorize($context, $tools, $this->expectedPlanDigest);
        $this->scopeVerifier->verifySource($scope, $context, $tools);
        $pin = new ProviderPin($tools[$this->plan->verifier], $context->registry->verifierDigest('build', $this->plan->verifier), $this->plan->budget);
        $result = $this->executor->execute($pin, $this->plan->arguments, $scope->root, $this->plan->environment);
        if (! $result instanceof BoundedResult || ExecutionOutcome::Completed !== $result->outcome || 0 !== $result->exitCode) {
            throw DocumentationProvenanceException::buildFailed($this->plan->verifier);
        }
        $this->scopeVerifier->verifyTools($scope, $tools);
        $context->source->verifyAfterBuild($scope, $tools['git']);
        $context->output->verify($scope->output);

        return json_encode([
            'schema_version' => '1.0',
            'control' => 'build',
            'context_digest' => $context->digest,
            'plan_digest' => $digest,
            'artifact_digest' => $context->output->artifactDigest,
            'exit_code' => $result->exitCode,
            'stdout_base64' => base64_encode($result->stdout),
            'stderr_base64' => base64_encode($result->stderr),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
