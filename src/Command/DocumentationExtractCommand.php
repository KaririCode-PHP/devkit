<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationExamples;
use KaririCode\Devkit\Core\DocumentationSymbols;
use KaririCode\Devkit\Documentation\DeclarationsRecord;
use KaririCode\Devkit\Documentation\ExampleIndexRecord;
use KaririCode\Devkit\Exception\InvalidDocumentationCommandArgumentsException;
use Override;

/**
 * Lists the PHP examples of a project's documentation, or the PHP types that its sources declare, with their members
 * and docblocks.
 *
 * @internal
 */
final class DocumentationExtractCommand extends AbstractCommand
{
    public function __construct(private readonly bool $examples) {}

    #[Override]
    public function name(): string
    {
        return $this->examples ? 'docs:examples' : 'docs:extract';
    }

    #[Override]
    public function description(): string
    {
        return $this->examples
            ? 'Index PHP examples and parse status without execution (host, JSON)'
            : 'Index named PHP types and declared methods without loading code (host, JSON)';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        if ([] !== $arguments) {
            throw InvalidDocumentationCommandArgumentsException::duringExtraction();
        }

        $root = $devkit->context()->projectRoot;
        $document = $this->examples
            ? ExampleIndexRecord::fields(new DocumentationExamples()->extract($root))
            : DeclarationsRecord::fields(new DocumentationSymbols()->extract($root));
        $this->line(json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return 0;
    }
}
