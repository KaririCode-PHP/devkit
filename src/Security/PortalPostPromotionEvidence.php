<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/** Authenticated prior decision, independent retrieval and separately reviewed post-promotion record. */
final readonly class PortalPostPromotionEvidence
{
    public function __construct(
        public PortalPromotionEvidence $prePromotion,
        public string $expectedDecisionDigest,
        public PortalAcquisitionReceipt $acquisition,
        public PortalControlEvidence $publication,
    ) {}
}
