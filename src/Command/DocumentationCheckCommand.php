<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationLint;
use KaririCode\Devkit\Core\DocumentationProvenance;
use Override;

final class DocumentationCheckCommand extends AbstractCommand
{
    public function __construct(private readonly bool $provenance)
    {
    }

    #[Override]
    public function name(): string
    {
        return $this->provenance ? 'docs:provenance' : 'docs:lint';
    }

    #[Override]
    public function description(): string
    {
        return $this->provenance
            ? 'Verify documentation source bytes against Git HEAD (host, JSON)'
            : 'Check supported Markdown structure and local links (host, JSON)';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        if (['--help'] === $arguments || ['-h'] === $arguments) {
            $this->line('Usage: kcode ' . $this->name());

            return 0;
        }
        if ([] !== $arguments) {
            throw new InvalidArgumentException('Unexpected documentation check arguments.');
        }

        $root = $devkit->context()->projectRoot;
        $report = $this->provenance
            ? new DocumentationProvenance()->verify($root)
            : new DocumentationLint()->check($root);
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [] === $report['issues'] ? 0 : 1;
    }
}
