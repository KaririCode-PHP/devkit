<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationInventory;
use Override;

final class DocumentationCommand extends AbstractCommand
{
    public function __construct(private readonly bool $verify)
    {
    }

    #[Override]
    public function name(): string
    {
        return $this->verify ? 'docs:verify' : 'docs:discover';
    }

    #[Override]
    public function description(): string
    {
        return $this->verify
            ? 'Check minimum documentation source structure (host, JSON)'
            : 'Inventory documentation sources with SHA-256 hashes (host, JSON)';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        if (['--help'] === $arguments || ['-h'] === $arguments) {
            $this->line('Usage: kcode ' . $this->name());

            return 0;
        }
        if ([] !== $arguments) {
            throw new InvalidArgumentException('Unexpected documentation command arguments.');
        }

        $report = (new DocumentationInventory())->discover($devkit->context()->projectRoot);
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $this->verify && [] !== $report['issues'] ? 1 : 0;
    }
}
