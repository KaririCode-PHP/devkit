<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/** A phase-specific evaluation, not permission to publish anything from the candidate checkout. */
final readonly class PortalAdmissionDecision
{
    public string $digest;

    public function __construct(
        public PortalAdmissionResult $result,
        public string $contextDigest,
        public string $evidenceDigest,
        public string $artifactDigest,
    ) {
        $this->digest = hash('sha256', json_encode([
            'schema_version' => '1.0',
            'result' => $result->value,
            'context_digest' => $contextDigest,
            'evidence_digest' => $evidenceDigest,
            'artifact_digest' => $artifactDigest,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
}
