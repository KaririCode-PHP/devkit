<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationQuality;
use KaririCode\Devkit\Documentation\ApiCoverageRecord;
use KaririCode\Devkit\Documentation\CoverageMinimum;
use KaririCode\Devkit\Documentation\ExampleVerificationRecord;
use KaririCode\Devkit\Exception\InvalidDocumentationCommandArgumentsException;
use Override;

/**
 * Measures how much of the API of a project has a docblock, or checks that the PHP examples of its documentation parse.
 *
 * @internal
 */
final class DocumentationQualityCommand extends AbstractCommand
{
    public function __construct(private readonly bool $examples) {}

    #[Override]
    public function name(): string
    {
        return $this->examples ? 'docs:examples:verify' : 'docs:coverage';
    }

    #[Override]
    public function description(): string
    {
        return $this->examples
            ? 'Gate PHP example tokenizer syntax without execution (host, JSON)'
            : 'Measure direct API candidate PHPDoc presence (host, JSON)';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode ' . $this->name() . ($this->examples ? ' [--require-complete]' : ' [--min=0..100]');
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $root = $devkit->context()->projectRoot;

        return $this->examples ? $this->verifyExamples($root, $arguments) : $this->measureCoverage($root, $arguments);
    }

    /** @param list<string> $arguments */
    private function verifyExamples(string $root, array $arguments): int
    {
        if ([] !== $arguments && ['--require-complete'] !== $arguments) {
            throw InvalidDocumentationCommandArgumentsException::withCompletionRequirement();
        }
        $verification = new DocumentationQuality()->verifyExamples($root, [] !== $arguments);
        $this->line(json_encode(ExampleVerificationRecord::fields($verification), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [] === $verification->issues ? 0 : 1;
    }

    /** @param list<string> $arguments */
    private function measureCoverage(string $root, array $arguments): int
    {
        $minimum = 1 === \count($arguments) ? CoverageMinimum::ofOption($arguments[0]) : null;
        if ([] !== $arguments && ! $minimum instanceof CoverageMinimum) {
            throw InvalidDocumentationCommandArgumentsException::withPercentageMinimum();
        }
        $coverage = new DocumentationQuality()->coverage($root, $minimum);
        $this->line(json_encode(ApiCoverageRecord::fields($coverage), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [] === $coverage->issues ? 0 : 1;
    }
}
