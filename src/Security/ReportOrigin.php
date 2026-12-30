<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidProviderScanReportException;
use KaririCode\Devkit\ValueObject\Sha256;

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
        public string $version,
        public Sha256 $sha256,
        public Sha256 $scope,
    ) {
        if (1 !== preg_match('/\A[a-z][a-z0-9-]{0,63}\z/', $provider) || 1 !== preg_match('/\A[A-Za-z0-9][A-Za-z0-9.+_-]{0,63}\z/', $version)) {
            throw InvalidProviderScanReportException::malformedMetadata();
        }
    }
}
