<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationEvidenceIntegrity;
use KaririCode\Devkit\Core\DocumentationTraceability;
use KaririCode\Devkit\Core\DocumentationTraceabilityCoverage;
use Override;

final class DocumentationEngineeringCommand extends AbstractCommand
{
    public function __construct(private readonly bool $evidence)
    {
    }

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
    public function execute(Devkit $devkit, array $arguments): int
    {
        if (['--help'] === $arguments || ['-h'] === $arguments) {
            $this->line('Usage: kcode ' . $this->name() . ' [--strict]');

            return 0;
        }
        if ([] !== $arguments && ['--strict'] !== $arguments) {
            throw new InvalidArgumentException('Expected --strict or no arguments.');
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
