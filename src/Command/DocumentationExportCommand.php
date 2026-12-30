<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationKnowledgeExport;
use KaririCode\Devkit\Exception\InvalidDocumentationCommandArgumentsException;
use Override;

/**
 * Writes the knowledge artifact of the project: the hashes of its documents, examples and declarations.
 *
 * @internal
 */
final class DocumentationExportCommand extends AbstractCommand
{
    #[Override]
    public function name(): string
    {
        return 'docs:export';
    }

    #[Override]
    public function description(): string
    {
        return 'Export versioned documentation knowledge and section hashes (host, JSON)';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode docs:export [--provenance | --release=TAG]';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $tag = null;
        if (1 === \count($arguments) && str_starts_with($arguments[0], '--release=')) {
            $tag = substr($arguments[0], 10);
        } elseif ([] !== $arguments && ['--provenance'] !== $arguments) {
            throw InvalidDocumentationCommandArgumentsException::duringExport();
        }

        $report = new DocumentationKnowledgeExport()->build($devkit->context()->projectRoot, ['--provenance'] === $arguments, $tag);
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return true === $report['passed'] ? 0 : 1;
    }
}
