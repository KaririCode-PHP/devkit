<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * One control of a release admission and the reason it ended as it did.
 *
 * @internal
 */
final readonly class ReleaseControl
{
    public function __construct(
        public ReleaseControlId $id,
        public ReleaseReason $reason,
    ) {}
}
