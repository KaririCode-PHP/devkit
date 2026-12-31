<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\PackageName;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * A knowledge export that passed its inspection, with the sources, the declarations and the references that it states;
 * its package and the digest of its bytes identify it.
 *
 * @internal
 */
final readonly class AdmittedExport
{
    public Sha256 $sha256;

    /**
     * @param array<string, Sha256> $sources The digest of each source, by its path
     * @param list<SymbolIdentity> $symbols
     * @param list<Reference> $references
     */
    public function __construct(
        public PackageName $package,
        public string $bytes,
        public ?GitRevision $revision = null,
        public ?ReleaseTag $tag = null,
        public array $sources = [],
        public array $symbols = [],
        public array $references = [],
    ) {
        $this->sha256 = Sha256::of($bytes);
    }
}
