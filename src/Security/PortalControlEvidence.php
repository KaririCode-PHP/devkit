<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/** The report comes from the protected verifier; the record pin comes from its authenticated host. */
final readonly class PortalControlEvidence
{
    public function __construct(
        public string $record,
        public string $expectedDigest,
        public string $report,
    ) {}

    public function verify(PortalEvidenceContext $context): PortalControlRecord
    {
        return PortalControlRecord::verify($this->record, $this->expectedDigest, $this->report, $context);
    }
}
