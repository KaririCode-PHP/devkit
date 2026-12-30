<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationPortalCatalog;
use KaririCode\Devkit\Documentation\PortalCatalogRecord;
use KaririCode\Devkit\Exception\MissingDocumentationArtifactArgumentException;
use KaririCode\Devkit\Exception\UnreadableKnowledgeArtifactException;
use Override;

/**
 * Writes the catalog of a documentation portal from the knowledge exports of its components.
 *
 * @internal
 */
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
    protected function usage(): string
    {
        return 'kcode docs:portal [--preview] FILE [FILE...]';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $preview = '--preview' === ($arguments[0] ?? null);
        if ($preview) {
            array_shift($arguments);
        }
        if ([] === $arguments) {
            throw MissingDocumentationArtifactArgumentException::withArtifactPaths();
        }
        $artifacts = [];
        foreach ($arguments as $path) {
            if (! is_file($path) || false === ($bytes = @file_get_contents($path))) {
                throw UnreadableKnowledgeArtifactException::fileCannotBeRead($path);
            }
            $artifacts[] = $bytes;
        }
        $catalog = new DocumentationPortalCatalog()->build($artifacts, ! $preview);
        $this->line(json_encode(PortalCatalogRecord::fields($catalog), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $catalog->passed ? 0 : 1;
    }
}
