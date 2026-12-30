<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\DigestFormat;
use KaririCode\Devkit\Exception\InvalidProviderScanReportException;

/**
 * What one provider reported about one scope: its status and its normalized findings, never its raw output.
 *
 * @internal
 */
final readonly class ProviderScanReport
{
    /** Most findings one provider report holds. */
    public const int MAX_FINDINGS = 10_000;

    public string $provider;
    public string $version;
    public string $sha256;
    public string $scope;

    /** @var list<SecurityFinding> */
    public array $findings;

    /** @param list<SecurityFinding> $findings */
    public function __construct(ReportOrigin $origin, public ScanStatus $status, array $findings)
    {
        if (1 !== preg_match('/\A[a-z][a-z0-9-]{0,63}\z/', $origin->provider)
            || 1 !== preg_match('/\A[A-Za-z0-9][A-Za-z0-9.+_-]{0,63}\z/', $origin->version)
            || 1 !== preg_match(DigestFormat::SHA256, $origin->sha256)
            || 1 !== preg_match(DigestFormat::SHA256, $origin->scope)
            || ! array_is_list($findings) || \count($findings) > self::MAX_FINDINGS) {
            throw InvalidProviderScanReportException::malformedMetadata();
        }
        $copy = [];
        foreach ($findings as $finding) {
            if (! $finding instanceof SecurityFinding) {
                throw InvalidProviderScanReportException::wrongFindingType();
            }
            $copy[] = $finding;
        }
        $this->provider = $origin->provider;
        $this->version = $origin->version;
        $this->sha256 = $origin->sha256;
        $this->scope = $origin->scope;
        $this->findings = $copy;
    }
}
