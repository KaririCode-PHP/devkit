<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

final readonly class SignedPolicyEnvelope
{
    public function __construct(
        public string $json,
        public string $signature,
        public string $digest,
    ) {}
}
