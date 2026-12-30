<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * One scan as its evidence records it: the provider reports, the policy decision, the source the scan covered
 * and the SHA-256 of the evidence document. SecurityReport renders it.
 *
 * @internal
 */
final readonly class ScanResult
{
    /**
     * @param list<ProviderScanReport> $reports
     * @param array{passed: bool, reasons: list<string>} $decision
     */
    public function __construct(
        public array $reports,
        public array $decision,
        public ScannedSource $source,
        public string $evidenceSha256,
    ) {}
}
