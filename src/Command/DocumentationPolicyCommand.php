<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationInventory;
use KaririCode\Devkit\Core\DocumentationLint;
use KaririCode\Devkit\Core\DocumentationProvenance;
use KaririCode\Devkit\Core\DocumentationQuality;
use KaririCode\Devkit\Core\DocumentationReferences;
use KaririCode\Devkit\Documentation\AnchorRecord;
use KaririCode\Devkit\Documentation\ExampleVerificationRecord;
use KaririCode\Devkit\Documentation\InventoryRecord;
use KaririCode\Devkit\Documentation\LintRecord;
use KaririCode\Devkit\Documentation\ProvenanceRecord;
use KaririCode\Devkit\Exception\InvalidDocumentationCommandArgumentsException;
use KaririCode\Devkit\Exception\UnexpectedDocumentationPolicyArgumentException;
use Override;

/**
 * Checks the anchors of the documents, or runs every documentation check as one policy.
 *
 * @internal
 */
final class DocumentationPolicyCommand extends AbstractCommand
{
    public function __construct(private readonly bool $referencesOnly) {}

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
    protected function usage(): string
    {
        return 'kcode ' . $this->name() . ($this->referencesOnly ? '' : ' [--min=0..100] [--require-complete] [--provenance]');
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $root = $devkit->context()->projectRoot;
        if ($this->referencesOnly) {
            return $this->references($root, $arguments);
        }

        $options = $this->options($arguments);
        $quality = new DocumentationQuality();
        $checks = [
            'structure' => InventoryRecord::fields(new DocumentationInventory()->discover($root)),
            'lint' => LintRecord::fields(new DocumentationLint()->check($root)),
            'references' => AnchorRecord::fields(new DocumentationReferences()->check($root)),
            'coverage' => $quality->coverage($root, $options['minimum']),
            'examples' => ExampleVerificationRecord::fields($quality->verifyExamples($root, $options['strict'])),
        ];
        if ($options['provenance']) {
            $checks['provenance'] = ProvenanceRecord::fields(new DocumentationProvenance()->verify($root));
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

    /**
     * Print the reference check alone, which takes no argument.
     *
     * @param list<string> $arguments
     */
    private function references(string $root, array $arguments): int
    {
        if ([] !== $arguments) {
            throw InvalidDocumentationCommandArgumentsException::duringReferenceCheck();
        }
        $report = new DocumentationReferences()->check($root);
        $this->line(json_encode(AnchorRecord::fields($report), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [] === $report->issues ? 0 : 1;
    }

    /**
     * Read the policy options, each at most once, and refuse any other argument.
     *
     * @param list<string> $arguments
     *
     * @return array{minimum: ?int, strict: bool, provenance: bool}
     */
    private function options(array $arguments): array
    {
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
                throw UnexpectedDocumentationPolicyArgumentException::unexpectedOrDuplicate($argument);
            }
        }

        return ['minimum' => $minimum, 'strict' => $strict, 'provenance' => $provenance];
    }
}
