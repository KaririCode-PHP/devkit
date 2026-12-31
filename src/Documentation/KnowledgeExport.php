<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What a project publishes of its documentation: its sources, declarations and links, and the result of its
 * checks. The commit it was built from and the release are there only when they were asked for.
 *
 * @internal
 */
final readonly class KnowledgeExport
{
    /** @var list<string> The issues of every check, each after the name of its section */
    public array $issues;

    public function __construct(
        public Inventory $inventory,
        public Declarations $declarations,
        public Architecture $architecture,
        public Traceability $traceability,
        public ExampleVerification $examples,
        public LintReport $lint,
        public AnchorReport $references,
        public ?ProvenanceReport $provenance = null,
        public ?ReleaseReport $release = null,
    ) {
        $issues = [];
        foreach ([
            KnowledgeSection::Inventory->value => $inventory->issues,
            KnowledgeSection::Traceability->value => $traceability->issues,
            KnowledgeSection::Examples->value => $examples->issues,
            KnowledgeSection::Lint->value => $lint->issues,
            KnowledgeSection::References->value => $references->issues,
            KnowledgeSection::Provenance->value => $provenance->issues ?? [],
            KnowledgeSection::Release->value => $release->issues ?? [],
        ] as $section => $messages) {
            foreach ($messages as $message) {
                $issues[] = $section . ': ' . $message;
            }
        }
        $this->issues = $issues;
    }
}
