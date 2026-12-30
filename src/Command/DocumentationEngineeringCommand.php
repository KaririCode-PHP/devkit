<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationEvidenceIntegrity;
use KaririCode\Devkit\Core\DocumentationTraceability;
use KaririCode\Devkit\Core\DocumentationTraceabilityCoverage;
use KaririCode\Devkit\Exception\InvalidDocumentationCommandArgumentsException;
use Override;

/**
 * Verifies the pinned digests of the evidence files, or measures which contracts have an implementation and a
 * verification link.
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
        } else {
            $traceability = new DocumentationTraceability()->build($root, $strict);
            $report = new DocumentationTraceabilityCoverage()->build($traceability['sources'], $traceability['contracts'], $traceability['links'], $strict);
            $report['issues'] = [...$traceability['issues'], ...$report['issues']];
        }
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [] === $report['issues'] ? 0 : 1;
    }
}
