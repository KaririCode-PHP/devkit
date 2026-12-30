<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A knowledge export that passed its inspection, identified by its package and by the digest of its bytes.
 *
 * @internal
 */
final readonly class AdmittedExport
{
    public string $sha256;

    /**
     * @param list<SymbolIdentity> $symbols
     * @param list<Reference> $references
     */
    public function __construct(
        public string $package,
        public string $bytes,
        public ?string $revision = null,
        public ?string $tag = null,
        public array $symbols = [],
        public array $references = [],
    ) {
        $this->sha256 = hash('sha256', $bytes);
    }
}
