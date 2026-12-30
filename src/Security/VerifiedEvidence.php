<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Scan evidence that verified, in numbers.
 *
 * @internal
 */
final readonly class VerifiedEvidence
{
    public function __construct(
        public Sha256 $sha256,
        public int $findings,
        public int $blocking,
    ) {}
}
