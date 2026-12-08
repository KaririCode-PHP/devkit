<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationPortalCatalog;
use Override;
use RuntimeException;

final class DocumentationPortalCommand extends AbstractCommand
{
    #[Override]
    public function name(): string
    {
        return 'docs:portal';
    }

    #[Override]
    public function description(): string
    {
        return 'Project admitted exports into a versioned portal catalog (host, JSON)';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        if (['--help'] === $arguments || ['-h'] === $arguments) {
            $this->line('Usage: kcode docs:portal [--preview] FILE [FILE...]');

            return 0;
        }
        $preview = '--preview' === ($arguments[0] ?? null);
        if ($preview) {
            array_shift($arguments);
        }
        if ([] === $arguments) {
            throw new InvalidArgumentException('Expected knowledge artifact file paths.');
        }
        $artifacts = [];
        foreach ($arguments as $path) {
            if (! is_file($path) || false === ($bytes = file_get_contents($path))) {
                throw new RuntimeException('Cannot read knowledge artifact: ' . $path);
            }
            $artifacts[] = $bytes;
        }
        $report = new DocumentationPortalCatalog()->build($artifacts, ! $preview);
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $report['passed'] ? 0 : 1;
    }
}
