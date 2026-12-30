<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationKnowledgeFederation;
use KaririCode\Devkit\Core\DocumentationKnowledgeIntegrity;
use KaririCode\Devkit\Documentation\FederationRecord;
use KaririCode\Devkit\Documentation\KnowledgeInspectionRecord;
use KaririCode\Devkit\Exception\MissingDocumentationArtifactArgumentException;
use KaririCode\Devkit\Exception\UnreadableKnowledgeArtifactException;
use Override;

/**
 * Verifies one exported knowledge artifact, or joins several into one federation document.
 *
 * @internal
 */
final class DocumentationKnowledgeCommand extends AbstractCommand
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
    public function execute(Devkit $devkit, array $arguments): int
    {
        $publication = '--publication' === ($arguments[0] ?? null);
        if ($publication) {
            array_shift($arguments);
        }
        $artifacts = $this->artifacts($arguments);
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

    /**
     * Read the artifact files in order: exactly one to verify, one or more to federate.
     *
     * @param list<string> $paths
     *
     * @return non-empty-list<string>
     */
    private function artifacts(array $paths): array
    {
        if ([] === $paths || (! $this->federation && 1 !== \count($paths))) {
            throw MissingDocumentationArtifactArgumentException::withArtifactPaths();
        }

        $artifacts = [];
        foreach ($paths as $path) {
            if (! is_file($path) || false === ($bytes = file_get_contents($path))) {
                throw UnreadableKnowledgeArtifactException::fileCannotBeRead($path);
            }
            $artifacts[] = $bytes;
        }

        return $artifacts;
    }
}
