<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Security\ImageSelection;
use KaririCode\Devkit\Security\SecurityPolicy;

/**
 * Holds what `security:image` may do once the owner policy and the image are admitted: scan this one image, and judge
 * what is found by this policy.
 *
 * @internal
 */
final readonly class AdmittedImageScan
{
    public function __construct(
        public SecurityPolicy $policy,
        public ImageSelection $image,
    ) {}
}
