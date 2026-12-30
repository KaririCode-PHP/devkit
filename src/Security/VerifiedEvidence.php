<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Scan evidence that verified, in numbers.
 *
 * @internal
 */
final readonly class VerifiedEvidence
{
    public function __construct(
        public string $sha256,
        public int $findings,
        public int $blocking,
    ) {}
}
