<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\AnchorReport;
use KaririCode\Devkit\Documentation\LinkFragment;
use KaririCode\Devkit\Documentation\MarkdownLink;
use KaririCode\Devkit\Exception\UnreadableDocumentationSourceException;

/**
 * Validate simple local Markdown fragments using a bounded ASCII anchor profile.
 *
 * @internal
 */
final readonly class DocumentationReferences
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    public function check(string $root): AnchorReport
    {
        $documents = $this->documents($root);
        $anchors = [];
        foreach ($documents as $path => $lines) {
            $anchors[$path] = $this->anchors($lines);
        }

        $checked = 0;
        $skipped = 0;
        $issues = [];
        foreach ($this->links($documents) as $link) {
            $fragment = $this->fragment($link);
            if (! $fragment instanceof LinkFragment) {
                continue;
            }
            $known = null === $fragment->document ? null : ($anchors[$fragment->document] ?? null);
            if (null === $known) {
                ++$skipped;

                continue;
            }
            ++$checked;
            if (! isset($known[$fragment->anchor])) {
                $issues[] = $link->path . ':' . $link->line . ': missing Markdown anchor: ' . $link->target;
            }
        }

        return new AnchorReport($checked, $skipped, $issues);
    }

    /**
     * The lines outside code fences of each Markdown source, by path.
     *
     * @return array<string, array<int, string>>
     */
    private function documents(string $root): array
    {
        $documents = [];
        foreach ($this->inventory->discover($root)->sources as $source) {
            if ('md' !== $source->extension()) {
                continue;
            }
            $text = file_get_contents($root . '/' . $source->path);
            if (false === $text || ! $source->matches($text)) {
                throw UnreadableDocumentationSourceException::markdownUnreadable($source->path);
            }
            $documents[$source->path] = MarkdownFences::prose(explode("\n", $text))->lines;
        }

        return $documents;
    }

    /**
     * The target of every inline link, with the document and the line that hold it. A line
     * with code or a backslash holds none.
     *
     * @param array<string, array<int, string>> $documents
     * @return list<MarkdownLink>
     */
    private function links(array $documents): array
    {
        $links = [];
        foreach ($documents as $path => $lines) {
            foreach ($lines as $number => $line) {
                if (str_contains($line, \chr(96)) || str_contains($line, '\\')) {
                    continue;
                }
                preg_match_all('~(?<!!)\[[^\[\]]+\]\(([^\s()<>]+)\)~', $line, $matches);
                foreach ($matches[1] as $target) {
                    $links[] = new MarkdownLink($path, $number, $target);
                }
            }
        }

        return $links;
    }

    /**
     * The document and the anchor a link names, from the document that holds it; null for a
     * target without a fragment. The document is null when the target is outside the bounded
     * profile: absolute, with a query or a scheme, outside the project, or with an anchor
     * that is not lowercase ASCII.
     */
    private function fragment(MarkdownLink $link): ?LinkFragment
    {
        $parts = explode('#', $link->target, 2);
        if (! isset($parts[1]) || '' === $parts[1]) {
            return null;
        }
        $file = $parts[0];
        $anchor = rawurldecode($parts[1]);
        if (str_starts_with($file, '/') || str_contains($file, '?') || 1 === preg_match('~^[a-z][a-z0-9+.-]*:~i', $file) || 1 !== preg_match('~^[a-z0-9_-]+$~D', $anchor)) {
            return new LinkFragment(null, $anchor);
        }

        return new LinkFragment('' === $file ? $link->path : $this->relative($link->path, rawurldecode($file)), $anchor);
    }

    /**
     * Return null when headings or HTML require a full renderer.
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
            $heading = trim((string) preg_replace('~\s+#+$~', '', $match[1]));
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

    private function relative(string $path, string $target): ?string
    {
        if (str_contains($target, "\0") || str_contains($target, '\\') || str_starts_with($target, '/')) {
            return null;
        }
        $parts = [];
        foreach (explode('/', \dirname($path) . '/' . $target) as $part) {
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
