<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/** All current independently authenticated pre-promotion evidence, not a verdict. */
final readonly class PortalPromotionEvidence
{
    /** @param list<PortalControlEvidence> $controls */
    public function __construct(
        public array $controls,
        public string $expectedSetDigest,
        public PortalApplicability $applicability,
    ) {}
}
