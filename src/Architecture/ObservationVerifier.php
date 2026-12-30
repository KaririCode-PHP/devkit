<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * The verifier that made an observation, by its name in the policy and the SHA-256 of its code.
 *
 * @internal
 */
final readonly class ObservationVerifier
{
    public function __construct(
        public string $id,
        public string $sha256,
    ) {}
}
