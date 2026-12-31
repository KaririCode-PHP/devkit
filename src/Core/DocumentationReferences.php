<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\AnchorReport;
use KaririCode\Devkit\Documentation\MarkdownLink;
use KaririCode\Devkit\Documentation\Prose;
use KaririCode\Devkit\Exception\UnreadableDocumentationSourceException;

/**
 * Checks that the links to a heading of a Markdown document lead to a heading that exists.
 *
 * The anchors are derived here, for headings of ASCII letters, digits, spaces, `_` and `-`. A document with any other
 * heading, a quotation or raw HTML takes a renderer to know its anchors, so the links to it are counted as skipped.
 *
 * @internal
 */
final readonly class DocumentationReferences
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    public function check(string $root): AnchorReport
    {
        $documents = $this->documents($root);
        $anchors = array_map(fn(Prose $prose): ?array => $this->anchors($prose->lines), $documents);
        $checked = 0;
        $skipped = 0;
        $issues = [];
        foreach ($this->links($documents) as $link) {
            $document = $this->document($link);
            $known = null === $document ? null : ($anchors[$document] ?? null);
            if (null === $known) {
                ++$skipped;

                continue;
            }
            ++$checked;
            if (! isset($known[$link->anchor])) {
                $issues[] = $link->path . ':' . $link->line . ': missing Markdown anchor: ' . $link->target;
            }
        }

        return new AnchorReport($checked, $skipped, $issues);
    }

    /** @return array<string, Prose> The text of each Markdown source, by path */
    private function documents(string $root): array
    {
        $documents = [];
        foreach ($this->inventory->discover($root)->sources as $source) {
            if (! $source->isMarkdown()) {
                continue;
            }
            $text = @file_get_contents($root . '/' . $source->path);
            if (false === $text || ! $source->matches($text)) {
                throw UnreadableDocumentationSourceException::markdownUnreadable($source->path);
            }
            $documents[$source->path] = MarkdownFences::prose(explode("\n", $text));
        }

        return $documents;
    }

    /**
     * The links that name an anchor, in the order of the documents.
     *
     * @param array<string, Prose> $documents
     * @return list<MarkdownLink>
     */
    private function links(array $documents): array
    {
        $links = [];
        foreach ($documents as $path => $prose) {
            foreach ($prose->links($path) as $link) {
                if ('' !== $link->anchor) {
                    $links[] = $link;
                }
            }
        }

        return $links;
    }

    /**
     * The path of the document whose anchor a link names; null when the link leaves the project or its anchor is not
     * written in lowercase ASCII.
     */
    private function document(MarkdownLink $link): ?string
    {
        if (! $link->isLocal || 1 !== preg_match('~\A[a-z0-9_-]+\z~', $link->anchor)) {
            return null;
        }

        return '' === $link->file ? $link->path : $this->resolve($link->path, $link->file);
    }

    /**
     * The anchors of the headings; null when only a renderer can tell all of them.
     *
     * @param array<int, string> $lines
     * @return array<string, true>|null
     */
    private function anchors(array $lines): ?array
    {
        $anchors = [];
        foreach ($lines as $line) {
            if (1 === preg_match('~^\s*(?:<|>|[-=]{2,}\s*$)~', $line)) {
                return null;
            }
            if (1 !== preg_match('~^ {0,3}#{1,6}\s+(.+?)\s*$~', $line, $match)) {
                continue;
            }
            $heading = trim(Pattern::replace('~\s+#+$~', '', $match[1]));
            if (1 !== preg_match('~^[a-zA-Z0-9 _-]+$~D', $heading)) {
                return null;
            }
            $slug = str_replace(' ', '-', strtolower($heading));
            $candidate = $slug;
            for ($suffix = 1; isset($anchors[$candidate]); ++$suffix) {
                $candidate = $slug . '-' . $suffix;
            }
            $anchors[$candidate] = true;
        }

        return $anchors;
    }

    /** The path in the project of a file named from the folder of a document; null when it is outside the project. */
    private function resolve(string $path, ?string $file): ?string
    {
        if (null === $file || str_starts_with($file, '/')) {
            return null;
        }
        $parts = [];
        foreach (explode('/', \dirname($path) . '/' . $file) as $part) {
            if ('' === $part || '.' === $part) {
                continue;
            }
            if ('..' === $part) {
                if ([] === $parts) {
                    return null;
                }
                array_pop($parts);

                continue;
            }
            $parts[] = $part;
        }

        return implode('/', $parts);
    }
}
