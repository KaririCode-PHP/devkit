<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;

/** A protected invocation for a specific independent control review of the exact artifact. */
final readonly class PortalReviewPlan
{
    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     */
    public function __construct(
        public string $control,
        public string $verifier,
        public array $arguments,
        public array $environment,
        public ExecutionBudget $budget,
    ) {}

    /** @param array<string, string> $tools */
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
        if (! \in_array($this->control, ['content', 'examples', 'security', 'browser', 'publication'], true)) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }
        $context->registry->verifierDigest($this->control, $this->verifier);
        ksort($tools, SORT_STRING);
        $environment = $this->environment;
        ksort($environment, SORT_STRING);

        return hash('sha256', json_encode([
            'schema_version' => '1.0',
            'control' => $this->control,
            'context_digest' => $context->digest,
            'verifier' => $this->verifier,
            'tools' => $tools,
            'arguments' => $this->arguments,
            'environment' => $environment,
            'timeout_ms' => $this->budget->timeoutMs,
            'output_bytes' => $this->budget->outputBytes,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
}
