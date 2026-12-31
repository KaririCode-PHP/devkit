<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What the admission of a release artifact is decided on besides the artifact and the expected build: the
 * checksum file, the verification of the provenance, the SBOM and the scan evidence. ReleaseAdmission reads them.
 *
 * @internal
 */
final readonly class ReleaseRecords
{
    /**
     * @param string|null $checksum Bytes of the checksum file
     * @param string|null $sbom Bytes of the SBOM
     */
    public function __construct(
        public ?string $checksum,
        public ProvenanceEvidence $provenance,
        public ?string $sbom,
        public ScanEvidence $evidence,
    ) {}
}
