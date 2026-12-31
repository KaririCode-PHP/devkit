<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * The release of the Linux distribution an image is built on, as the scanner names it.
 *
 * @internal
 */
final readonly class DistributionRelease
{
    /** @param bool $ended Whether the release no longer receives security fixes */
    public function __construct(
        public string $name,
        public bool $ended,
    ) {}
}
