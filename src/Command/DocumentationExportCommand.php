<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationKnowledgeExport;
use KaririCode\Devkit\Documentation\KnowledgeExportRecord;
use KaririCode\Devkit\ValueObject\Refusal;
use Override;

/**
 * Writes the knowledge export of a project, which other commands verify, join and turn into a portal: its sources,
 * declarations, dependencies and traceability links, and the results of its checks.
 *
 * @internal
 */
final class DocumentationExportCommand extends AbstractDocumentationCommand
{
    private const string RELEASE = '--release=';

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
    protected function usage(): string
    {
        return 'kcode docs:export [--provenance | --release=TAG]';
    }

    #[Override]
    protected function document(Devkit $devkit, array $arguments): int
    {
        $tag = null;
        if (1 === \count($arguments) && str_starts_with($arguments[0], self::RELEASE)) {
            $tag = substr($arguments[0], \strlen(self::RELEASE));
        } elseif ([] !== $arguments && ['--provenance'] !== $arguments) {
            $this->error('Expected --provenance, --release=TAG or no arguments.');

            return 2;
        }

        $export = new DocumentationKnowledgeExport()->build($devkit->context()->projectRoot, ['--provenance'] === $arguments, $tag);
        if ($export instanceof Refusal) {
            return $this->refuse($export, 2);
        }
        $this->line(json_encode(KnowledgeExportRecord::fields($export), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return [] === $export->issues ? 0 : 1;
    }
}
