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
use KaririCode\Devkit\Documentation\CoverageMinimum;
use KaririCode\Devkit\Documentation\QualityPolicy;
use KaririCode\Devkit\Documentation\QualityReport;
use KaririCode\Devkit\Documentation\QualityReportRecord;
use KaririCode\Devkit\ValueObject\Refusal;
use Override;

/**
 * Checks the links to headings, or runs the documentation checks of a project together as one gate.
 *
 * @internal
 */
final class DocumentationPolicyCommand extends AbstractDocumentationCommand
{
    /** An argument that its refusal repeats: an option without a value, or a minimum. */
    private const string NAMEABLE = '/\A(?:--[a-z][a-z0-9-]{0,40}|--min=[0-9]{0,3})\z/';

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
    protected function document(Devkit $devkit, array $arguments): int
    {
        $root = $devkit->context()->projectRoot;
        if ($this->referencesOnly) {
            return $this->references($root, $arguments);
        }

        $policy = $this->policy($arguments);
        if ($policy instanceof Refusal) {
            return $this->refuse($policy, 2);
        }
        $quality = new DocumentationQuality();
        $report = new QualityReport(
            structure: new DocumentationInventory()->discover($root),
            lint: new DocumentationLint()->check($root),
            references: new DocumentationReferences()->check($root),
            coverage: $quality->coverage($root, $policy->minimum),
            examples: $quality->verifyExamples($root, $policy->requireComplete),
            provenance: $policy->provenance ? new DocumentationProvenance()->verify($root) : null,
        );
        $this->line(json_encode(QualityReportRecord::fields($report), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [] === $report->failed ? 0 : 1;
    }

    /**
     * Print the reference check alone, which takes no argument.
     *
     * @param list<string> $arguments
     */
    private function references(string $root, array $arguments): int
    {
        if ([] !== $arguments) {
            $this->error('Unexpected reference check arguments.');

            return 2;
        }
        $report = new DocumentationReferences()->check($root);
        $this->line(json_encode(AnchorRecord::fields($report), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [] === $report->issues ? 0 : 1;
    }

    /**
     * Read the policy options, each at most once, and refuse any other argument.
     *
     * @param list<string> $arguments
     */
    private function policy(array $arguments): QualityPolicy|Refusal
    {
        $minimum = null;
        $requireComplete = false;
        $provenance = false;
        foreach ($arguments as $argument) {
            $asked = CoverageMinimum::ofOption($argument);
            if ($asked instanceof CoverageMinimum && ! $minimum instanceof CoverageMinimum) {
                $minimum = $asked;
            } elseif ('--require-complete' === $argument && ! $requireComplete) {
                $requireComplete = true;
            } elseif ('--provenance' === $argument && ! $provenance) {
                $provenance = true;
            } else {
                return new Refusal('Unexpected or duplicate documentation policy argument' . (1 === preg_match(self::NAMEABLE, $argument) ? ': ' . $argument : '.'));
            }
        }

        return new QualityPolicy($minimum, $requireComplete, $provenance);
    }
}
