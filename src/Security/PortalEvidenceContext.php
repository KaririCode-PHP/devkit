<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidEvidenceContextException;

/** Expected identities supplied by the trusted admission host, not by a report. */
final readonly class PortalEvidenceContext
{
    public string $digest;

    private function __construct(
        public PortalInventory $source,
        public PortalOutputInventory $output,
        public PortalVerifierRegistry $registry,
        public string $runId,
    ) {
        $this->digest = hash('sha256', json_encode([
            'schema_version' => '1.0',
            'profile' => PortalPolicy::PROFILE,
            'repository' => $source->repository,
            'revision' => $source->revision,
            'tree' => $source->tree,
            'source_digest' => $source->digest,
            'artifact_digest' => $output->artifactDigest,
            'owner_digest' => $source->ownerDigest,
            'registry_digest' => $registry->digest,
            'run_id' => $runId,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    public static function bind(PortalInventory $source, PortalOutputInventory $output, PortalVerifierRegistry $registry, string $runId): self
    {
        if (! hash_equals($source->digest, $output->sourceDigest)
            || ! hash_equals($source->ownerDigest, $registry->ownerDigest)
            || 1 !== preg_match('/\A[0-9a-f]{32}\z/', $runId)) {
            throw InvalidEvidenceContextException::malformed();
        }

        return new self($source, $output, $registry, $runId);
    }
}
