<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * One finished scan: the canonical evidence it left, with its SHA-256, and what that evidence says. SecurityReport
 * renders it.
 *
 * @internal
 */
final readonly class ScanResult
{
    /**
     * @param string $evidence Canonical bytes of the evidence document
     * @param list<ProviderScanReport> $reports The reports the evidence holds, in its order
     */
    public function __construct(
        public RunId $runId,
        public ScannedSource $source,
        public string $evidence,
        public Sha256 $evidenceSha256,
        public array $reports,
        public PolicyDecision $decision,
    ) {}
}
