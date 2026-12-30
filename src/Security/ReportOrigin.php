<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Where a provider report comes from: the provider, the version and executable SHA-256 it is pinned to,
 * and the scan scope it was produced for. ProviderScanReport checks them when it is built.
 *
 * @internal
 */
final readonly class ReportOrigin
{
    public function __construct(
        public string $provider,
        public string $version,
        public string $sha256,
        public string $scope,
    ) {}
}
