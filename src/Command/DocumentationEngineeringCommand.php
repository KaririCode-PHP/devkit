<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationEvidenceIntegrity;
use KaririCode\Devkit\Core\DocumentationTraceability;
use KaririCode\Devkit\Core\DocumentationTraceabilityCoverage;
use KaririCode\Devkit\Documentation\EvidenceRecord;
use KaririCode\Devkit\Documentation\TraceabilityCoverageRecord;
use KaririCode\Devkit\Exception\InvalidDocumentationCommandArgumentsException;
use Override;

/**
 * Checks the evidence files of a project against their pinned digests, or measures which specifications and interfaces
 * are linked to an implementation and to a test.
 *
 * @internal
 */
final class DocumentationEngineeringCommand extends AbstractCommand
{
    public function __construct(private readonly bool $evidence) {}

    #[Override]
    public function name(): string
    {
        return $this->evidence ? 'docs:evidence:verify' : 'docs:traceability:coverage';
    }

    #[Override]
    public function description(): string
    {
        return $this->evidence ? 'Verify pinned evidence digests (host, JSON)' : 'Measure explicit implementation and verification links (host, JSON)';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode ' . $this->name() . ' [--strict]';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        if ([] !== $arguments && ['--strict'] !== $arguments) {
            throw InvalidDocumentationCommandArgumentsException::withStrictMode();
        }
        $root = $devkit->context()->projectRoot;
        $strict = [] !== $arguments;
        if ($this->evidence) {
            $report = new DocumentationEvidenceIntegrity()->verify($root, $strict);
            $document = EvidenceRecord::fields($report);
        } else {
            $report = new DocumentationTraceabilityCoverage()->build(new DocumentationTraceability()->build($root, $strict), $strict);
            $document = TraceabilityCoverageRecord::fields($report);
        }
        $this->line(json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [] === $report->issues ? 0 : 1;
    }
}
