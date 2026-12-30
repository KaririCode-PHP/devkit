<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationArtifactFiles;
use KaririCode\Devkit\Core\DocumentationPortalCatalog;
use KaririCode\Devkit\Documentation\PortalCatalogRecord;
use KaririCode\Devkit\ValueObject\Refusal;
use Override;

/**
 * Writes the catalog of a documentation portal from the knowledge exports of its components.
 *
 * @internal
 */
final class DocumentationPortalCommand extends AbstractDocumentationCommand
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
    protected function document(Devkit $devkit, array $arguments): int
    {
        $preview = '--preview' === ($arguments[0] ?? null);
        if ($preview) {
            array_shift($arguments);
        }
        if ([] === $arguments) {
            $this->error('Expected knowledge artifact file paths.');

            return 2;
        }
        $artifacts = DocumentationArtifactFiles::read($arguments);
        if ($artifacts instanceof Refusal) {
            return $this->refuse($artifacts, 2);
        }
        $catalog = new DocumentationPortalCatalog()->build($artifacts, ! $preview);
        $this->line(json_encode(PortalCatalogRecord::fields($catalog), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $catalog->passed ? 0 : 1;
    }
}
