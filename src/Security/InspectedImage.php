<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What Trivy says it scanned, so that a reader can tell a clean image from one it could not look into.
 *
 * @internal
 */
final readonly class InspectedImage
{
    /**
     * @param string $id Digest of the image configuration, as `sha256:<digest>`
     * @param DistributionRelease|null $release Null when the image is built on no distribution Trivy detects
     * @param list<string> $inventories The package inventories Trivy checked, in byte order
     */
    public function __construct(
        public string $id,
        public ?DistributionRelease $release,
        public array $inventories,
    ) {}
}
