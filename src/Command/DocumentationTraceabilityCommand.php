<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationTraceability;
use KaririCode\Devkit\Documentation\TraceabilityRecord;
use KaririCode\Devkit\Exception\InvalidDocumentationCommandArgumentsException;
use Override;

/**
 * Checks the links that docs/traceability.json declares between the documents, the code and the tests of a project.
 *
 * @internal
 */
final class DocumentationTraceabilityCommand extends AbstractCommand
{
    #[Override]
    public function name(): string
    {
        return 'docs:traceability';
    }

    #[Override]
    public function description(): string
    {
        return 'Verify explicit documentation links and source identities (host, JSON)';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode docs:traceability [--require-manifest]';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        if ([] !== $arguments && ['--require-manifest'] !== $arguments) {
            throw InvalidDocumentationCommandArgumentsException::withManifest();
        }

        $report = new DocumentationTraceability()->build($devkit->context()->projectRoot, [] !== $arguments);
        $this->line(json_encode(TraceabilityRecord::fields($report), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [] === $report->issues ? 0 : 1;
    }
}
