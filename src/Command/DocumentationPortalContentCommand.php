<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationPortalContent;
use Override;
use RuntimeException;

final class DocumentationPortalContentCommand extends AbstractCommand
{
    #[Override]
    public function name(): string
    {
        return 'docs:portal:content';
    }

    #[Override]
    public function description(): string
    {
        return 'Hydrate portal pages from an admitted artifact and local source hashes (host, JSON)';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        if (['--help'] === $arguments || ['-h'] === $arguments) {
            $this->line('Usage: kcode docs:portal:content [--preview] FILE');

            return 0;
        }
        $preview = '--preview' === ($arguments[0] ?? null);
        if ($preview) {
            array_shift($arguments);
        }
        if (1 !== \count($arguments)) {
            throw new InvalidArgumentException('Expected one knowledge artifact file.');
        }
        $path = $arguments[0];
        if (! is_file($path) || false === ($bytes = file_get_contents($path))) {
            throw new RuntimeException('Cannot read knowledge artifact: ' . $path);
        }
        $report = new DocumentationPortalContent()->build($devkit->context()->projectRoot, $bytes, ! $preview);
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return true === $report['passed'] ? 0 : 1;
    }
}
