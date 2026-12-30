<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * The provenance record DevKit ships: the one project it is for, by the digest of its manifest, and the published
 * values that project holds.
 *
 * @internal
 */
final readonly class PublicProvenanceRecord
{
    /** @param list<PublicOccurrence> $occurrences */
    public function __construct(
        public Sha256 $manifestSha256,
        public array $occurrences,
    ) {}
}
