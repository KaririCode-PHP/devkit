<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationArtifactFiles;
use KaririCode\Devkit\Core\DocumentationKnowledgeFederation;
use KaririCode\Devkit\Core\DocumentationKnowledgeIntegrity;
use KaririCode\Devkit\Documentation\FederationRecord;
use KaririCode\Devkit\Documentation\KnowledgeInspectionRecord;
use KaririCode\Devkit\ValueObject\Refusal;
use Override;

/**
 * Inspects one knowledge export, or joins several into one federation.
 *
 * @internal
 */
final class DocumentationKnowledgeCommand extends AbstractDocumentationCommand
{
    public function __construct(private readonly bool $federation) {}

    #[Override]
    public function name(): string
    {
        return $this->federation ? 'docs:federate' : 'docs:export:verify';
    }

    #[Override]
    public function description(): string
    {
        return $this->federation
            ? 'Build a cross-component index from admitted knowledge artifacts (host, JSON)'
            : 'Inspect an exported knowledge artifact without executing source code (host, JSON)';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode ' . $this->name() . ' [--publication] FILE' . ($this->federation ? ' [FILE...]' : '');
    }

    #[Override]
    protected function document(Devkit $devkit, array $arguments): int
    {
        $publication = '--publication' === ($arguments[0] ?? null);
        if ($publication) {
            array_shift($arguments);
        }
        // One artifact to verify, one or more to federate.
        if ([] === $arguments || (! $this->federation && 1 !== \count($arguments))) {
            $this->error('Expected knowledge artifact file paths.');

            return 2;
        }
        $artifacts = DocumentationArtifactFiles::read($arguments);
        if ($artifacts instanceof Refusal) {
            return $this->refuse($artifacts, 2);
        }
        if ($this->federation) {
            $federation = new DocumentationKnowledgeFederation()->build($artifacts, $publication);
            $document = FederationRecord::fields($federation);
            $passed = $federation->passed;
        } else {
            $inspection = new DocumentationKnowledgeIntegrity()->inspect($artifacts[0]);
            $document = KnowledgeInspectionRecord::fields($inspection);
            $passed = $publication ? $inspection->publicationEligible : $inspection->passed;
        }
        $this->line(json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $passed ? 0 : 1;
    }
}
