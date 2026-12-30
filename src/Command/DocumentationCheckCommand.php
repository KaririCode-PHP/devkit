<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationLint;
use KaririCode\Devkit\Core\DocumentationProvenance;
use KaririCode\Devkit\Documentation\LintRecord;
use KaririCode\Devkit\Documentation\ProvenanceRecord;
use KaririCode\Devkit\Exception\InvalidDocumentationCommandArgumentsException;
use Override;

/**
 * Checks the Markdown documents of a project, or whether its documentation sources are the ones of the commit checked
 * out.
 *
 * @internal
 */
final class DocumentationCheckCommand extends AbstractCommand
{
    public function __construct(private readonly bool $provenance) {}

    #[Override]
    public function name(): string
    {
        return $this->provenance ? 'docs:provenance' : 'docs:lint';
    }

    #[Override]
    public function description(): string
    {
        return $this->provenance
            ? 'Verify documentation source bytes against Git HEAD (host, JSON)'
            : 'Check supported Markdown structure and local links (host, JSON)';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        if ([] !== $arguments) {
            throw InvalidDocumentationCommandArgumentsException::duringCheck();
        }

        $root = $devkit->context()->projectRoot;
        if ($this->provenance) {
            $report = new DocumentationProvenance()->verify($root);
            $document = ProvenanceRecord::fields($report);
        } else {
            $report = new DocumentationLint()->check($root);
            $document = LintRecord::fields($report);
        }
        $this->line(json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [] === $report->issues ? 0 : 1;
    }
}
