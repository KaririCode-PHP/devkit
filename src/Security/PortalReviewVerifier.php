<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\DocumentationProvenanceException;

/**
 * Executes a protected review driver and retains its raw receipt. A successful
 * process is not proof of coverage or semantic correctness. The owner must
 * independently review the driver, its complete executable closure and the
 * results, including manual findings and documented limits. Publication here
 * means pre-promotion review only; it cannot verify the published bytes.
 * The host provides an exclusive, isolated checkout and complete built artifact.
 */
final readonly class PortalReviewVerifier
{
    public function __construct(
        private PortalReviewPlan $plan,
        private string $expectedPlanDigest,
        private PortalScopeVerifier $scopeVerifier = new PortalScopeVerifier(),
        private PinnedProviderExecutor $executor = new PinnedProviderExecutor(),
    ) {}

    /** @param array<string, string> $tools */
    public function verify(PortalScope $scope, PortalEvidenceContext $context, array $tools): string
    {
        $digest = $this->plan->authorize($context, $tools, $this->expectedPlanDigest);
        $this->verifyInputs($scope, $context, $tools);
        $pin = new ProviderPin($tools[$this->plan->verifier], $context->registry->verifierDigest($this->plan->control, $this->plan->verifier), $this->plan->budget);
        $result = $this->executor->execute($pin, $this->plan->arguments, $scope->root, $this->plan->environment);
        if (! $result instanceof BoundedResult || ExecutionOutcome::Completed !== $result->outcome || 0 !== $result->exitCode || '' === trim($result->stdout)) {
            throw DocumentationProvenanceException::reviewExecutionFailed($this->plan->verifier);
        }
        $this->verifyInputs($scope, $context, $tools);

        return json_encode([
            'schema_version' => '1.0',
            'control' => $this->plan->control,
            ...('publication' === $this->plan->control ? ['phase' => 'pre-promotion'] : []),
            'context_digest' => $context->digest,
            'plan_digest' => $digest,
            'artifact_digest' => $context->output->artifactDigest,
            'exit_code' => $result->exitCode,
            'stdout_base64' => base64_encode($result->stdout),
            'stderr_base64' => base64_encode($result->stderr),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** @param array<string, string> $tools */
    private function verifyInputs(PortalScope $scope, PortalEvidenceContext $context, array $tools): void
    {
        $this->scopeVerifier->verifyTools($scope, $tools);
        $context->source->verifyAfterBuild($scope, $tools['git']);
        $context->output->verify($scope->output);
    }
}
