<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationExamples;
use KaririCode\Devkit\Core\DocumentationSymbols;
use Override;

final class DocumentationExtractCommand extends AbstractCommand
{
    public function __construct(private readonly bool $examples)
    {
    }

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
        if (['--help'] === $arguments || ['-h'] === $arguments) {
            $this->line('Usage: kcode ' . $this->name());

            return 0;
        }
        if ([] !== $arguments) {
            throw new InvalidArgumentException('Unexpected documentation extraction arguments.');
        }

        $root = $devkit->context()->projectRoot;
        $report = $this->examples
            ? new DocumentationExamples()->extract($root)
            : new DocumentationSymbols()->extract($root);
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return 0;
    }
}
