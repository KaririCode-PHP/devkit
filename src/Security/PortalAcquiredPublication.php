<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/** Owner-pinned readiness and independent acquisition; no post-promotion verdict. */
final readonly class PortalAcquiredPublication
{
    public function __construct(
        public PortalPromotionEvidence $prePromotion,
        public string $expectedDecisionDigest,
        public PortalAcquisitionReceipt $acquisition,
    ) {}
}
