<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationInventory;
use KaririCode\Devkit\Documentation\InventoryRecord;
use KaririCode\Devkit\Exception\InvalidDocumentationCommandArgumentsException;
use Override;

/**
 * Lists the documentation sources of a project, or fails when a required one or the metadata of the package is missing.
 *
 * @internal
 */
final class DocumentationCommand extends AbstractCommand
{
    public function __construct(private readonly bool $verify) {}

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
        if ([] !== $arguments) {
            throw InvalidDocumentationCommandArgumentsException::duringInventory();
        }

        $inventory = new DocumentationInventory()->discover($devkit->context()->projectRoot);
        $this->line(json_encode(InventoryRecord::fields($inventory), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $this->verify && [] !== $inventory->issues ? 1 : 0;
    }
}
