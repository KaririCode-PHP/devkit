<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * One package inventory of an image, such as the packages of its distribution or of one language, and the
 * vulnerabilities reported for it.
 *
 * @internal
 */
final readonly class ImageInventory
{
    /** @param list<SecurityFinding> $findings */
    public function __construct(
        public string $name,
        public array $findings,
    ) {}
}
