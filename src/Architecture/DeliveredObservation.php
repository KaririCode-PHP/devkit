<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * The bytes of an observation as a trusted transport delivered them, with the digest, the context and the artifacts
 * they are checked against.
 *
 * @internal
 */
final readonly class DeliveredObservation
{
    /** @param array<string, string> $artifacts Bytes by name */
    public function __construct(
        public string $bytes,
        public string $trustedDigest,
        public ObservationContext $expected,
        public array $artifacts,
    ) {}
}
