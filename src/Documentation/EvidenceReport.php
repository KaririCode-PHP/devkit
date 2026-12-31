<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * The comparison of the evidence files of a project with the digests its manifest pins. Without a manifest
 * there is no digest of it and nothing is checked.
 *
 * @internal
 */
final readonly class EvidenceReport
{
    /** @param list<string> $issues */
    public function __construct(
        public ?Sha256 $manifestSha256,
        public int $checked,
        public array $issues,
    ) {}
}
