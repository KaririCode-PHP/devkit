<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\GitEntry;
use KaririCode\Devkit\Documentation\GitFileMode;
use KaririCode\Devkit\Documentation\GitHead;
use KaririCode\Devkit\Documentation\ObjectFormat;
use KaririCode\Devkit\Documentation\ObjectName;
use KaririCode\Devkit\Documentation\ProvenanceReport;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Exception\DocumentationProvenanceException;
use KaririCode\Devkit\Exception\InvalidDocumentationRepositoryException;
use KaririCode\Devkit\ValueObject\GitRevision;

/**
 * Checks that the documentation sources of a project are the ones of the commit it has checked out, and that none of
 * that commit is missing.
 *
 * The bytes are compared as Git stores them, without its filters, so a checkout that converts line endings differs. It
 * shows where the sources come from, not that they are right.
 *
 * @internal
 */
final readonly class DocumentationProvenance
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    public function verify(string $root): ProvenanceReport
    {
        $executor = new ProcessExecutor($root);
        $head = $this->head($executor);
        $tree = $this->tree($executor, $head->revision);
        $inventory = $this->inventory->discover($root);
        $issues = $inventory->issues;
        $seen = [];
        foreach ($inventory->sources as $source) {
            $seen[$source->path] = true;
            $expected = $tree[$source->path] ?? null;
            if (null === $expected || ! $this->matches($root, $source, $expected, $head->format)) {
                $issues[] = 'Source does not match revision: ' . $source->path;
            }
        }

        foreach ($tree as $path => $entry) {
            if (! isset($seen[$path]) && $this->inventory->acceptsPath($path)) {
                $issues[] = 'Tracked source missing from inventory: ' . $path;
            }
        }

        sort($issues, SORT_STRING);

        return new ProvenanceReport($head, \count($seen), $issues);
    }

    /** The commit of HEAD, in a repository whose root is the project root. */
    private function head(ProcessExecutor $executor): GitHead
    {
        if ('' !== trim($this->git($executor, ['rev-parse', '--show-prefix']))) {
            throw InvalidDocumentationRepositoryException::projectNotRepositoryRoot();
        }

        $format = ObjectFormat::tryFrom(trim($this->git($executor, ['rev-parse', '--show-object-format'])));
        if (null === $format) {
            throw InvalidDocumentationRepositoryException::unsupportedObjectFormat();
        }

        $revision = trim($this->git($executor, ['rev-parse', '--verify', 'HEAD^{commit}']));

        return new GitHead(GitRevision::tryFrom($revision) ?? throw DocumentationProvenanceException::invalidRevision(), $format);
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

    /** @return array<string, GitEntry> The entries of the tree of a revision, by path */
    private function tree(ProcessExecutor $executor, GitRevision $revision): array
    {
        $entries = [];
        foreach (explode("\0", $this->git($executor, ['ls-tree', '-r', '-z', '--full-tree', $revision->digits])) as $entry) {
            if ('' === $entry) {
                continue;
            }
            if (1 !== preg_match('~\A(?<mode>[0-9]+) [a-z]+ (?<name>[0-9a-f]+)\t(?<path>.+)\z~s', $entry, $match)) {
                throw DocumentationProvenanceException::malformedTreeEntry();
            }
            $name = ObjectName::tryFrom($match['name']) ?? throw DocumentationProvenanceException::malformedTreeEntry();
            $entries[$match['path']] = new GitEntry(GitFileMode::tryFrom($match['mode']), $name);
        }

        return $entries;
    }

    /** Whether the source is still the file the inventory hashed, and the one the tree records. */
    private function matches(string $root, Source $source, GitEntry $expected, ObjectFormat $format): bool
    {
        if (! $expected->mode instanceof GitFileMode) {
            return false;
        }

        $file = $root . '/' . $source->path;
        if (is_link($file)) {
            return false;
        }
        $bytes = @file_get_contents($file);
        if (false === $bytes || ! $source->matches($bytes)) {
            return false;
        }

        return ObjectName::ofFile($bytes, $format)->equals($expected->name);
    }
}
