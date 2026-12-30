<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What the admission of a release artifact is decided on besides the artifact and the expected source: the
 * checksum file, the verification of the provenance, the SBOM and the scan evidence. ReleaseAdmission reads them.
 *
 * @internal
 *
 * @phpstan-import-type Result from ReleaseProvenance
 */
final readonly class ReleaseRecords
{
    /**
     * @param string|null $checksum Bytes of the checksum file
     * @param array{tool_sha256: string, bundle_sha256: string|null, result: Result|null} $provenance `result` is null when no verification was run
     * @param string|null $sbom Bytes of the SBOM
     * @param array{bytes: string|null, sha256: string, configuration: SecurityConfiguration|null, policy: SecurityPolicy|null} $evidence
     */
    public function __construct(
        public ?string $checksum,
        public array $provenance,
        public ?string $sbom,
        public array $evidence,
    ) {}
}
