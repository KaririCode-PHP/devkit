<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * One published value of the public provenance record: where the scanner reports it, and what the file and the line
 * that hold it have to be.
 *
 * @internal
 */
final readonly class PublicOccurrence
{
    /**
     * @param string $path Within the project
     * @param string $position Start and end of the value, as `line:column-line:column`
     * @param string $text The whole line
     * @param Sha256 $sourceSha256 Digest of the whole file
     */
    public function __construct(
        public string $path,
        public int $line,
        public string $position,
        public string $text,
        public Sha256 $sourceSha256,
    ) {}
}
