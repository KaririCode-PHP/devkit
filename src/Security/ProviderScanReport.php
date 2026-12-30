<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidProviderScanReportException;
use KaririCode\Devkit\ValueObject\Sha256;
use KaririCode\Devkit\ValueObject\ToolVersion;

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
    public ToolVersion $version;
    public Sha256 $sha256;
    public Sha256 $scope;

    /** @var list<SecurityFinding> */
    public array $findings;

    /** @param list<SecurityFinding> $findings */
    public function __construct(ReportOrigin $origin, public ScanStatus $status, array $findings)
    {
        if (! array_is_list($findings) || \count($findings) > self::MAX_FINDINGS) {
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
