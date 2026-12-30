<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidProviderScanReportException;
use KaririCode\Devkit\ValueObject\Sha256;
use KaririCode\Devkit\ValueObject\ToolVersion;

/**
 * Says where a provider report comes from: the provider, the version and the executable it is pinned to, and the scan
 * scope the report was produced for.
 *
 * @internal
 */
final readonly class ReportOrigin
{
    public function __construct(
        public string $provider,
        public ToolVersion $version,
        public Sha256 $sha256,
        public Sha256 $scope,
    ) {
        if (1 !== preg_match(ConfiguredProvider::ID, $provider)) {
            throw InvalidProviderScanReportException::malformedMetadata();
        }
    }
}
