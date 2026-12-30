<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The result of every documentation check of a project, and which of them found an issue.
 *
 * @internal
 */
final readonly class QualityReport
{
    /** @var list<string> The names that the document gives to the failed checks */
    public array $failed;

    public function __construct(
        public Inventory $structure,
        public LintReport $lint,
        public AnchorReport $references,
        public ApiCoverage $coverage,
        public ExampleVerification $examples,
        public ?ProvenanceReport $provenance = null,
    ) {
        $this->failed = array_keys(array_filter([
            'structure' => $structure->issues,
            'lint' => $lint->issues,
            'references' => $references->issues,
            'coverage' => $coverage->issues,
            'examples' => $examples->issues,
            'provenance' => $provenance->issues ?? [],
        ]));
    }
}
