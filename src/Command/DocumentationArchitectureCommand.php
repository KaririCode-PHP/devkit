<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationArchitecture;
use KaririCode\Devkit\Core\DocumentationArchitectureBoundaries;
use KaririCode\Devkit\Core\DocumentationSymbols;
use KaririCode\Devkit\Documentation\ArchitectureRecord;
use KaririCode\Devkit\Documentation\BoundaryReportRecord;
use KaririCode\Devkit\ValueObject\Refusal;
use Override;

/**
 * Writes the dependencies, the coupling and the cycles between the PHP declarations of a project, and fails when a
 * dependency crosses a forbidden boundary.
 *
 * @internal
 */
final class DocumentationArchitectureCommand extends AbstractDocumentationCommand
{
    #[Override]
    public function name(): string
    {
        return 'docs:architecture';
    }

    #[Override]
    public function description(): string
    {
        return 'Index declaration dependencies, coupling and cycles (host, JSON)';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode docs:architecture [--forbid=SourceNamespace:TargetNamespace]';
    }

    #[Override]
    protected function document(Devkit $devkit, array $arguments): int
    {
        $boundaries = new DocumentationArchitectureBoundaries();
        $rules = $boundaries->parse($arguments);
        if ($rules instanceof Refusal) {
            return $this->refuse($rules, 2);
        }

        $symbols = new DocumentationSymbols()->extract($devkit->context()->projectRoot)->symbols;
        $architecture = new DocumentationArchitecture()->build($symbols);
        $report = $boundaries->check($architecture->edges, $rules);
        $document = [...ArchitectureRecord::fields($architecture), 'boundaries' => BoundaryReportRecord::fields($report)];
        $this->line(json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [] === $report->violations ? 0 : 1;
    }
}
