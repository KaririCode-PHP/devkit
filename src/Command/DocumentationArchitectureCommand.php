<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationArchitecture;
use KaririCode\Devkit\Core\DocumentationSymbols;
use Override;

final class DocumentationArchitectureCommand extends AbstractCommand
{
    #[Override]
    public function name(): string
    {
        return 'docs:architecture';
    }

    #[Override]
    public function description(): string
    {
        return 'Index declaration dependencies, coupling and cycles (host, JSON)';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        if (['--help'] === $arguments || ['-h'] === $arguments) {
            $this->line('Usage: kcode docs:architecture');

            return 0;
        }
        if ([] !== $arguments) {
            throw new InvalidArgumentException('Unexpected documentation architecture arguments.');
        }

        $symbols = new DocumentationSymbols()->extract($devkit->context()->projectRoot)['symbols'];
        $report = new DocumentationArchitecture()->build($symbols);
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return 0;
    }
}
