<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * An artifact, the SHA-256 the caller computed for it and the Sigstore bundle that is to attest it.
 * ReleaseProvenance verifies the bundle for these bytes.
 *
 * @internal
 */
final readonly class ArtifactAttestation
{
    /**
     * @param string $path Canonical path of the artifact
     * @param string $sha256 SHA-256 the caller computed; the attestation has to name these bytes
     * @param string $bundle Bytes of the Sigstore bundle: one JSON document, or one for each line
     */
    public function __construct(
        public string $path,
        public string $sha256,
        public string $bundle,
    ) {}
}
