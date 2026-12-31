<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The results of the checks that `docs:quality` runs on a project, and which of them found an issue.
 *
 * @internal
 */
final readonly class QualityReport
{
    /** @var list<QualityCheck> The checks that found an issue, in the order of the document */
    public array $failed;

    public function __construct(
        public Inventory $structure,
        public LintReport $lint,
        public AnchorReport $references,
        public ApiCoverage $coverage,
        public ExampleVerification $examples,
        public ?ProvenanceReport $provenance = null,
    ) {
        $this->failed = array_values(array_filter(QualityCheck::cases(), static fn(QualityCheck $check): bool => [] !== match ($check) {
            QualityCheck::Structure => $structure->issues,
            QualityCheck::Lint => $lint->issues,
            QualityCheck::References => $references->issues,
            QualityCheck::Coverage => $coverage->issues,
            QualityCheck::Examples => $examples->issues,
            QualityCheck::Provenance => $provenance->issues ?? [],
        }));
    }
}
