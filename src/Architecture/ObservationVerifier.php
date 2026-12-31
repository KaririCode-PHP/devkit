<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Identifies the verifier that made an observation, by its name in the policy and the SHA-256 of its code.
 *
 * @internal
 */
final readonly class ObservationVerifier
{
    /** @param non-empty-string $id */
    public function __construct(
        public string $id,
        public Sha256 $sha256,
    ) {}

    public function equals(self $other): bool
    {
        return $this->id === $other->id && $this->sha256->equals($other->sha256);
    }
}
