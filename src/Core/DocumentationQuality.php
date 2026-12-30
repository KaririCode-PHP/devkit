<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Opt-in documentation gates. No example or application code is executed.
 *
 * @internal
 *
 * @phpstan-type Missing array{owner: string, kind: string, name: string, line: int}
 * @phpstan-type Example array{path: string, startLine: int, endLine: int, sha256: string, syntax: string}
 */
final readonly class DocumentationQuality
{
    public function __construct(
        private DocumentationSymbols $symbols = new DocumentationSymbols(),
        private DocumentationExamples $examples = new DocumentationExamples(),
    ) {}

    /** @return array{schemaVersion: string, candidates: int, documented: int, undocumented: int, percentage: ?float, minimum: ?int, missing: list<Missing>, issues: list<string>} */
    public function coverage(string $root, ?int $minimum = null): array
    {
        $candidates = 0;
        $documented = 0;
        $missing = [];
        foreach ($this->symbols->extract($root)['apiSurfaces'] as $surface) {
            $candidates += $surface['candidates'];
            $documented += $surface['documented'];
            foreach ($surface['items'] as $item) {
                if (! $item['documented'] && \in_array($item['status'], ['candidate', 'explicit-api'], true)) {
                    $missing[] = [
                        'owner' => $surface['name'],
                        'kind' => $item['kind'],
                        'name' => $item['name'],
                        'line' => $item['line'],
                    ];
                }
            }
        }

        $percentage = 0 === $candidates ? null : 100.0 * (float) $documented / (float) $candidates;

        return [
            'schemaVersion' => '1.0',
            'candidates' => $candidates,
            'documented' => $documented,
            'undocumented' => $candidates - $documented,
            'percentage' => null === $percentage ? null : round($percentage, 2),
            'minimum' => $minimum,
            'missing' => $missing,
            'issues' => $this->minimumIssues($candidates, $documented, $minimum),
        ];
    }

    /**
     * The issue of a positive minimum that the documented candidates miss, or that has no
     * candidate to measure.
     *
     * @return list<string>
     */
    private function minimumIssues(int $candidates, int $documented, ?int $minimum): array
    {
        if (null === $minimum || $minimum <= 0) {
            return [];
        }
        if (0 === $candidates) {
            return ['No API candidates: coverage threshold cannot be established.'];
        }

        return 100 * $documented < $minimum * $candidates ? ['PHPDoc presence is below the requested minimum.'] : [];
    }

    /** @return array{schemaVersion: string, parsed: int, invalid: int, fragments: int, requireComplete: bool, examples: list<Example>, issues: list<string>} */
    public function verifyExamples(string $root, bool $requireComplete = false): array
    {
        $examples = $this->examples->extract($root)['examples'];
        $parsed = 0;
        $invalid = 0;
        $fragments = 0;
        $issues = [];
        foreach ($examples as $example) {
            $location = $example['path'] . ':' . $example['startLine'];
            if ('parsed' === $example['syntax']) {
                ++$parsed;
            } elseif ('invalid' === $example['syntax']) {
                ++$invalid;
                $issues[] = $location . ': invalid PHP syntax';
            } else {
                ++$fragments;
                if ($requireComplete) {
                    $issues[] = $location . ': PHP fragment requires a complete opening tag';
                }
            }
        }

        return [
            'schemaVersion' => '1.0',
            'parsed' => $parsed,
            'invalid' => $invalid,
            'fragments' => $fragments,
            'requireComplete' => $requireComplete,
            'examples' => $examples,
            'issues' => $issues,
        ];
    }
}
