<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A section of a knowledge export that a page of the portal shows as the export has it. The portal does not
 * read the report, so its type is not known here.
 *
 * @internal
 */
final readonly class SectionReport
{
    public function __construct(
        public KnowledgeSection $section,
        public mixed $report,
    ) {}
}
