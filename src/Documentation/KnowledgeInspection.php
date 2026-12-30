<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\PackageName;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * What the inspection of a knowledge export found: its issues, and the identity, the sources, the declarations and the
 * references that it could read.
 *
 * @internal
 */
final readonly class KnowledgeInspection
{
    /** Whether the export is sound and its own checks passed. */
    public bool $passed;

    /** Whether it is also bound to the tag of a release, as an export has to be to be published. */
    public bool $publicationEligible;

    /**
     * @param list<string> $issues What the inspection refused, then the issues that the export records of its own checks
     * @param ?string $statedRevision What the export writes as its revision, which `docs:export:verify` repeats as it is
     * @param ?GitRevision $revision The same, when it is a revision
     * @param array<string, Sha256> $sources The digest of each source, by its path
     * @param list<SymbolIdentity> $symbols
     * @param list<Reference> $references
     */
    public function __construct(
        public array $issues,
        public ?PackageName $package = null,
        public ?string $statedRevision = null,
        public ?GitRevision $revision = null,
        public ?ReleaseTag $tag = null,
        public array $sources = [],
        public array $symbols = [],
        public array $references = [],
    ) {
        $this->passed = [] === $issues;
        $this->publicationEligible = $this->passed && $tag instanceof ReleaseTag;
    }
}
