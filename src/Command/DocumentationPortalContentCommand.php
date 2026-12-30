<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationArtifactFiles;
use KaririCode\Devkit\Core\DocumentationPortalContent;
use KaririCode\Devkit\Documentation\PortalContentRecord;
use KaririCode\Devkit\ValueObject\Refusal;
use Override;

/**
 * Writes the pages of a documentation portal from the knowledge export of one component and the source tree that it
 * lists.
 *
 * @internal
 */
final class DocumentationPortalContentCommand extends AbstractDocumentationCommand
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
    protected function usage(): string
    {
        return 'kcode docs:portal:content [--preview] FILE';
    }

    #[Override]
    protected function document(Devkit $devkit, array $arguments): int
    {
        $preview = '--preview' === ($arguments[0] ?? null);
        if ($preview) {
            array_shift($arguments);
        }
        if (1 !== \count($arguments)) {
            $this->error('Expected one knowledge artifact file.');

            return 2;
        }
        $artifacts = DocumentationArtifactFiles::read($arguments);
        if ($artifacts instanceof Refusal) {
            return $this->refuse($artifacts, 2);
        }
        $content = new DocumentationPortalContent()->build($devkit->context()->projectRoot, $artifacts[0], ! $preview);
        $this->line(json_encode(PortalContentRecord::fields($content), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $content->passed ? 0 : 1;
    }
}
