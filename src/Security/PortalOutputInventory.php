<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\DocumentationProvenanceException;

/** The expected artifact bytes of a controlled build, bound to a verified source inventory. */
final readonly class PortalOutputInventory
{
    public string $artifactDigest;
    public string $digest;

    /** @param non-empty-list<PortalArtifactFile> $files */
    private function __construct(
        public string $sourceDigest,
        public array $files,
    ) {
        $this->artifactDigest = self::artifactDigest($files);
        $this->digest = hash('sha256', json_encode([
            'schema_version' => '1.0',
            'source_digest' => $sourceDigest,
            'artifact_digest' => $this->artifactDigest,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    public static function capture(PortalScope $scope, PortalInventory $source): self
    {
        if ($scope->policy->repository !== $source->repository || ! hash_equals($scope->ownerDigest, $source->ownerDigest)) {
            throw DocumentationProvenanceException::candidateMismatch();
        }

        return new self($source->digest, PortalArtifactTree::inventory($scope->output));
    }

    /**
     * The trusted host supplies a complete independent materialization of the repeat build or
     * published output. This method does not authenticate the acquisition or conduct publication.
     */
    public function verify(string $materializedOutput): void
    {
        $actual = self::artifactDigest(PortalArtifactTree::inventory($materializedOutput));
        if (! hash_equals($this->artifactDigest, $actual)) {
            throw DocumentationProvenanceException::artifactMismatch();
        }
    }

    /** @param non-empty-list<PortalArtifactFile> $files */
    private static function artifactDigest(array $files): string
    {
        return hash('sha256', json_encode([
            'schema_version' => '1.0',
            'files' => $files,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
