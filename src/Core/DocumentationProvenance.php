<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\DocumentationProvenanceException;
use KaririCode\Devkit\Exception\InvalidDocumentationRepositoryException;

/**
 * Compare inventory bytes to the exact Git tree of HEAD, without filters.
 * This establishes scoped provenance, not a release or correctness certificate.
 *
 * @internal
 */
final readonly class DocumentationProvenance
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    /** @return array{schemaVersion: string, revision: string, objectFormat: string, checked: int, issues: list<string>} */
    public function verify(string $root): array
    {
        $executor = new ProcessExecutor($root);
        $head = $this->head($executor);
        $tree = $this->tree($executor, $head['revision']);
        $report = $this->inventory->discover($root);
        $issues = $report['issues'];
        $seen = [];
        foreach ($report['sources'] as $source) {
            $path = $source['path'];
            $seen[$path] = true;
            $expected = $tree[$path] ?? null;
            if (null === $expected || ! $this->matches($root, $source, $expected, $head['format'])) {
                $issues[] = 'Source does not match revision: ' . $path;
            }
        }

        foreach ($tree as $path => $entry) {
            if (! isset($seen[$path]) && $this->inventory->acceptsPath($path)) {
                $issues[] = 'Tracked source missing from inventory: ' . $path;
            }
        }

        sort($issues, SORT_STRING);

        return [
            'schemaVersion' => '1.0',
            'revision' => $head['revision'],
            'objectFormat' => $head['format'],
            'checked' => \count($seen),
            'issues' => $issues,
        ];
    }

    /**
     * The object format and the commit of HEAD, in a repository whose root is the project root.
     *
     * @return array{format: string, revision: string}
     */
    private function head(ProcessExecutor $executor): array
    {
        if ('' !== trim($this->git($executor, ['rev-parse', '--show-prefix']))) {
            throw InvalidDocumentationRepositoryException::projectNotRepositoryRoot();
        }

        $format = trim($this->git($executor, ['rev-parse', '--show-object-format']));
        if (! \in_array($format, ['sha1', 'sha256'], true)) {
            throw InvalidDocumentationRepositoryException::unsupportedObjectFormat();
        }

        $revision = trim($this->git($executor, ['rev-parse', '--verify', 'HEAD^{commit}']));
        if (1 !== preg_match('~^[0-9a-f]{40}([0-9a-f]{24})?$~D', $revision)) {
            throw DocumentationProvenanceException::invalidRevision();
        }

        return ['format' => $format, 'revision' => $revision];
    }

    /** @param list<string> $arguments */
    private function git(ProcessExecutor $executor, array $arguments): string
    {
        $result = $executor->execute('git', ['git', ...$arguments], false);
        if (! $result->success) {
            throw DocumentationProvenanceException::commandFailed($arguments[0]);
        }

        return $result->stdout;
    }

    /** @return array<string, array{mode: string, oid: string}> */
    private function tree(ProcessExecutor $executor, string $revision): array
    {
        $entries = [];
        foreach (explode("\0", $this->git($executor, ['ls-tree', '-r', '-z', '--full-tree', $revision])) as $entry) {
            if ('' === $entry) {
                continue;
            }
            if (1 !== preg_match('~^([0-9]+) [a-z]+ ([0-9a-f]+)\t(.+)$~sD', $entry, $parts)) {
                throw DocumentationProvenanceException::malformedTreeEntry();
            }
            $entries[$parts[3]] = ['mode' => $parts[1], 'oid' => $parts[2]];
        }

        return $entries;
    }

    /**
     * @param array{path: string, role: string, sha256: string} $source
     * @param array{mode: string, oid: string} $expected
     */
    private function matches(string $root, array $source, array $expected, string $format): bool
    {
        if (! \in_array($expected['mode'], ['100644', '100755'], true)) {
            return false;
        }

        $file = $root . '/' . $source['path'];
        if (is_link($file)) {
            return false;
        }
        $bytes = file_get_contents($file);
        if (false === $bytes || hash('sha256', $bytes) !== $source['sha256']) {
            return false;
        }

        return hash($format, 'blob ' . \strlen($bytes) . "\0" . $bytes) === $expected['oid'];
    }
}
