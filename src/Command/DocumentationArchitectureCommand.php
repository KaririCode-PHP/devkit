<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationArchitecture;
use KaririCode\Devkit\Core\DocumentationArchitectureBoundaries;
use KaririCode\Devkit\Core\DocumentationSymbols;
use Override;

/**
 * Indexes the dependencies, coupling and cycles between the declarations of a project and refuses forbidden ones.
 *
 * @internal
 */
final class DocumentationArchitectureCommand extends AbstractCommand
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
    public function execute(Devkit $devkit, array $arguments): int
    {
        $boundaries = new DocumentationArchitectureBoundaries();
        $rules = $boundaries->parse($arguments);

        $symbols = new DocumentationSymbols()->extract($devkit->context()->projectRoot)['symbols'];
        $report = new DocumentationArchitecture()->build($symbols);
        $violations = $boundaries->check($report['edges'], $rules);
        $report['boundaries'] = ['rules' => $rules, 'violations' => $violations];
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [] === $violations ? 0 : 1;
    }
}
