<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationInventory;
use KaririCode\Devkit\Core\DocumentationLint;
use KaririCode\Devkit\Core\DocumentationProvenance;
use KaririCode\Devkit\Core\DocumentationQuality;
use KaririCode\Devkit\Core\DocumentationReferences;
use Override;

final class DocumentationPolicyCommand extends AbstractCommand
{
    public function __construct(private readonly bool $referencesOnly)
    {
    }

    #[Override]
    public function name(): string
    {
        return $this->referencesOnly ? 'docs:references' : 'docs:quality';
    }

    #[Override]
    public function description(): string
    {
        return $this->referencesOnly
            ? 'Check bounded Markdown anchors (host, JSON)'
            : 'Aggregate opt-in documentation quality gates (host, JSON)';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        if (['--help'] === $arguments || ['-h'] === $arguments) {
            $this->line('Usage: kcode ' . $this->name() . ($this->referencesOnly ? '' : ' [--min=0..100] [--require-complete] [--provenance]'));

            return 0;
        }
        $root = $devkit->context()->projectRoot;
        $references = new DocumentationReferences();
        if ($this->referencesOnly) {
            if ([] !== $arguments) {
                throw new InvalidArgumentException('Unexpected reference check arguments.');
            }
            $report = $references->check($root);
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return [] === $report['issues'] ? 0 : 1;
        }

        $minimum = null;
        $strict = false;
        $provenance = false;
        foreach ($arguments as $argument) {
            if (null === $minimum && 1 === preg_match('/^--min=(100|[1-9]?[0-9])$/D', $argument, $match)) {
                $minimum = (int) $match[1];
            } elseif ('--require-complete' === $argument && ! $strict) {
                $strict = true;
            } elseif ('--provenance' === $argument && ! $provenance) {
                $provenance = true;
            } else {
                throw new InvalidArgumentException('Unexpected or duplicate documentation policy argument: ' . $argument);
            }
        }

        $quality = new DocumentationQuality();
        $checks = [
            'structure' => new DocumentationInventory()->discover($root),
            'lint' => new DocumentationLint()->check($root),
            'references' => $references->check($root),
            'coverage' => $quality->coverage($root, $minimum),
            'examples' => $quality->verifyExamples($root, $strict),
        ];
        if ($provenance) {
            $checks['provenance'] = new DocumentationProvenance()->verify($root);
        }
        $failed = [];
        foreach ($checks as $name => $check) {
            if ([] !== $check['issues']) {
                $failed[] = $name;
            }
        }
        $this->line(json_encode(['schemaVersion' => '1.0', 'passed' => [] === $failed, 'failed' => $failed, 'checks' => $checks], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [] === $failed ? 0 : 1;
    }
}
