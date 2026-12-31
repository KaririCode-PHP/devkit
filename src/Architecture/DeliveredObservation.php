<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Hands the assessment the bytes of an observation as a trusted transport delivered them, with the digest, the context
 * and the artifacts they are checked against.
 *
 * @internal
 */
final readonly class DeliveredObservation
{
    /** @param array<string, string> $artifacts Bytes by name */
    public function __construct(
        public string $bytes,
        public Sha256 $trustedDigest,
        public ObservationContext $expected,
        public array $artifacts,
    ) {}
}
