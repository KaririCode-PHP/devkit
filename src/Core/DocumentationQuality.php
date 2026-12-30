<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\ApiCoverage;
use KaririCode\Devkit\Documentation\CoverageMinimum;
use KaririCode\Devkit\Documentation\ExampleSyntax;
use KaririCode\Devkit\Documentation\ExampleVerification;
use KaririCode\Devkit\Documentation\MissingPhpDoc;

/**
 * Measures how much of the API of a project has a docblock, and checks that the PHP examples of its documentation
 * parse. No example is run.
 *
 * @internal
 */
final readonly class DocumentationQuality
{
    public function __construct(
        private DocumentationSymbols $symbols = new DocumentationSymbols(),
        private DocumentationExamples $examples = new DocumentationExamples(),
    ) {}

    public function coverage(string $root, ?CoverageMinimum $minimum = null): ApiCoverage
    {
        $candidates = 0;
        $documented = 0;
        $missing = [];
        foreach ($this->symbols->extract($root)->apiSurfaces as $surface) {
            $candidates += $surface->candidates;
            $documented += $surface->documented;
            foreach ($surface->items as $item) {
                if (! $item->documented && $item->status->isApi()) {
                    $missing[] = new MissingPhpDoc($surface->name, $item);
                }
            }
        }

        return new ApiCoverage($candidates, $documented, $minimum, $missing, $this->minimumIssues($candidates, $documented, $minimum));
    }

    /**
     * The issue of a positive minimum that the documented candidates miss, or that has no
     * candidate to measure.
     *
     * @return list<string>
     */
    private function minimumIssues(int $candidates, int $documented, ?CoverageMinimum $minimum): array
    {
        if (! $minimum instanceof CoverageMinimum || 0 === $minimum->percent) {
            return [];
        }
        if (0 === $candidates) {
            return ['No API candidates: coverage threshold cannot be established.'];
        }

        return $minimum->isMissedBy($documented, $candidates) ? ['PHPDoc presence is below the requested minimum.'] : [];
    }

    public function verifyExamples(string $root, bool $requireComplete = false): ExampleVerification
    {
        $examples = $this->examples->extract($root);
        $issues = [];
        foreach ($examples as $example) {
            $location = $example->path . ':' . $example->startLine;
            if (ExampleSyntax::Invalid === $example->syntax) {
                $issues[] = $location . ': invalid PHP syntax';
            } elseif ($requireComplete && ExampleSyntax::Fragment === $example->syntax) {
                $issues[] = $location . ': PHP fragment requires a complete opening tag';
            }
        }

        return new ExampleVerification($examples, $requireComplete, $issues);
    }
}
