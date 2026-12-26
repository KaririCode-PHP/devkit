<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;

/** A single owner-authorized build driver invocation on a protected host. */
final readonly class PortalBuildPlan
{
    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     */
    public function __construct(
        public string $verifier,
        public array $arguments,
        public array $environment,
        public ExecutionBudget $budget,
    ) {}

    /**
     * The expected digest is enrolled independently, never computed from a candidate
     * request. Environment values must contain no secrets: the protected plan is evidence.
     * @param array<string, string> $tools Exact executable locations on the verifier host
     */
    public function authorize(PortalEvidenceContext $context, array $tools, string $expectedDigest): string
    {
        $digest = $this->digest($context, $tools);
        if (! hash_equals($expectedDigest, $digest) || $this->budget->outputBytes > 8_388_608) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }

        return $digest;
    }

    /** @param array<string, string> $tools */
    public function digest(PortalEvidenceContext $context, array $tools): string
    {
        $context->registry->verifierDigest('build', $this->verifier);
        ksort($tools, SORT_STRING);
        $environment = $this->environment;
        ksort($environment, SORT_STRING);

        return hash('sha256', json_encode([
            'schema_version' => '1.0',
            'owner_digest' => $context->source->ownerDigest,
            'registry_digest' => $context->registry->digest,
            'verifier' => $this->verifier,
            'tools' => $tools,
            'arguments' => $this->arguments,
            'environment' => $environment,
            'timeout_ms' => $this->budget->timeoutMs,
            'output_bytes' => $this->budget->outputBytes,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
}
