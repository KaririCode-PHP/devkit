<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationKnowledgeExport;
use Override;

final class DocumentationExportCommand extends AbstractCommand
{
    #[Override]
    public function name(): string
    {
        return 'docs:export';
    }

    #[Override]
    public function description(): string
    {
        return 'Export versioned documentation knowledge and section hashes (host, JSON)';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        if (['--help'] === $arguments || ['-h'] === $arguments) {
            $this->line('Usage: kcode docs:export [--provenance | --release=TAG]');

            return 0;
        }
        $tag = null;
        if (1 === \count($arguments) && str_starts_with($arguments[0], '--release=')) {
            $tag = substr($arguments[0], 10);
        } elseif ([] !== $arguments && ['--provenance'] !== $arguments) {
            throw new InvalidArgumentException('Expected --provenance, --release=TAG or no arguments.');
        }

        $report = new DocumentationKnowledgeExport()->build($devkit->context()->projectRoot, ['--provenance'] === $arguments, $tag);
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return true === $report['passed'] ? 0 : 1;
    }
}
