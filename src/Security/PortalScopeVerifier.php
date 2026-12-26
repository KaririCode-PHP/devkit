<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\DocumentationProvenanceException;
use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;

/** Recomputes the scope evidence on a protected host; does not admit other controls. */
final readonly class PortalScopeVerifier
{
    public function __construct(private ExecutableVerifier $verifier = new ExecutableVerifier()) {}

    /**
     * Independently materialized pristine source and complete output, not paths supplied
     * by the candidate. The protected host owns the tool locations and the context.
     * This proves the inspected bytes and executable identities, not build execution,
     * interpreter scripts, runtime isolation or the authenticity of publication.
     *
     * @param array<string, string> $tools Exact owner-declared executable identities and paths
     */
    public function verify(PortalScope $scope, PortalEvidenceContext $context, array $tools, string $output): string
    {
        $source = $this->verifySource($scope, $context, $tools);
        $context->output->verify($output);

        return json_encode([
            'schema_version' => '1.0',
            'control' => 'scope',
            'context_digest' => $context->digest,
            'source_digest' => $source->digest,
            'artifact_digest' => $context->output->artifactDigest,
            'owner_digest' => $scope->ownerDigest,
            'toolchain' => $scope->policy->toolchain,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** @param array<string, string> $tools */
    public function verifySource(PortalScope $scope, PortalEvidenceContext $context, array $tools): PortalInventory
    {
        $this->verifyTools($scope, $tools);
        $source = PortalInventory::capture($scope, $context->source->revision, $context->source->tree, $tools['git']);
        if (! hash_equals($context->source->digest, $source->digest)) {
            throw DocumentationProvenanceException::candidateMismatch();
        }

        return $source;
    }

    /** @param array<string, string> $tools */
    public function verifyTools(PortalScope $scope, array $tools): void
    {
        if (! isset($tools['git']) || [] !== array_diff_key($scope->policy->toolchain, $tools)
            || [] !== array_diff_key($tools, $scope->policy->toolchain)) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }
        foreach ($scope->policy->toolchain as $id => $digest) {
            if (ExecutableAdmission::Verified !== $this->verifier->verify($tools[$id], $digest)) {
                throw DocumentationProvenanceException::untrustedTool($id);
            }
        }
    }
}
