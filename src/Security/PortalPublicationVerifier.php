<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\DocumentationProvenanceException;

/**
 * Post-promotion byte verification, separately bound to the pre-promotion record set.
 * The authenticated owner host supplies the independently retrieved complete output
 * and acquisition receipt; path separation is not proof of retrieval authenticity.
 */
final readonly class PortalPublicationVerifier
{
    public function __construct(
        private PortalControlSet $prePromotion,
        private string $expectedSetDigest,
        private PortalScopeVerifier $scopeVerifier = new PortalScopeVerifier(),
    ) {}

    /** @param array<string, string> $tools */
    public function verify(
        PortalScope $scope,
        PortalEvidenceContext $context,
        array $tools,
        PortalAcquisitionReceipt $acquisition,
    ): string {
        $this->verifyPrePromotion($context);
        $this->verifyAcquisition($scope, $acquisition);
        $this->scopeVerifier->verifyTools($scope, $tools);
        $context->source->verifyAfterBuild($scope, $tools['git']);
        $context->output->verify($acquisition->output);

        return json_encode([
            'schema_version' => '1.0',
            'control' => 'publication',
            'phase' => 'post-promotion',
            'context_digest' => $context->digest,
            'pre_promotion_digest' => $this->prePromotion->digest,
            'artifact_digest' => $context->output->artifactDigest,
            'acquisition_digest' => $acquisition->expectedDigest,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    private function verifyPrePromotion(PortalEvidenceContext $context): void
    {
        if (! hash_equals($context->digest, $this->prePromotion->contextDigest)
            || ! hash_equals($this->expectedSetDigest, $this->prePromotion->digest)
            || [] !== $this->prePromotion->nonPassingControls()) {
            throw DocumentationProvenanceException::publicationEvidenceMismatch();
        }
    }

    private function verifyAcquisition(PortalScope $scope, PortalAcquisitionReceipt $acquisition): void
    {
        $output = $acquisition->output;
        $receipt = $acquisition->receipt;
        clearstatcache(true);
        if ('/' === $output || realpath($output) !== $output
            || $output === $scope->checkout || str_starts_with($output, $scope->checkout . '/')
            || str_starts_with($scope->checkout, $output . '/')
            || '' === trim($receipt) || \strlen($receipt) > 8_388_608
            || ! hash_equals($acquisition->expectedDigest, hash('sha256', $receipt))) {
            throw DocumentationProvenanceException::publicationEvidenceMismatch();
        }
    }
}
