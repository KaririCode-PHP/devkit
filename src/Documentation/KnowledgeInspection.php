<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What the inspection of a knowledge export found: its issues, and the identity, the declarations and the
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
     * @param list<SymbolIdentity> $symbols
     * @param list<Reference> $references
     */
    public function __construct(
        public array $issues,
        public ?string $package = null,
        public ?string $revision = null,
        public ?string $tag = null,
        public array $symbols = [],
        public array $references = [],
    ) {
        $this->passed = [] === $issues;
        $this->publicationEligible = $this->passed && null !== $tag;
    }
}
