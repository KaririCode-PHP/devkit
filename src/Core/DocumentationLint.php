<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\LintReport;
use KaririCode\Devkit\Documentation\MarkdownLink;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\Exception\UnreadableDocumentationSourceException;

/**
 * Checks the Markdown documents of a project for links to files that the project does not have, code fences left open
 * and, in the READMEs, a main heading that is missing or repeated. It reads lines and renders nothing, so a link that
 * takes a whole Markdown parser to find is not checked.
 *
 * @internal
 */
final readonly class DocumentationLint
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    public function check(string $root): LintReport
    {
        $issues = [];
        $checked = 0;
        foreach ($this->inventory->discover($root)->sources as $source) {
            if (! $source->isMarkdown()) {
                continue;
            }

            $text = @file_get_contents($root . '/' . $source->path);
            if (false === $text || ! $source->matches($text)) {
                throw UnreadableDocumentationSourceException::markdownUnreadable($source->path);
            }

            ++$checked;
            array_push($issues, ...$this->documentIssues($root, $source, $text));
        }

        return new LintReport($checked, $issues);
    }

    /** @return list<string> */
    private function documentIssues(string $root, Source $source, string $text): array
    {
        $prose = MarkdownFences::prose(TextLines::of($text));
        $issues = [];
        foreach ($prose->links($source->path) as $link) {
            if ($link->isLocal && '' !== $link->file && ! $this->leadsToAFile($root, $link)) {
                $issues[] = $source->path . ':' . $link->line . ': missing or external local link: ' . $link->target;
            }
        }
        if ($prose->unclosed) {
            $issues[] = $source->path . ': unclosed fenced code block';
        }
        if (\in_array($source->role, [SourceRole::Overview, SourceRole::Translation], true) && 1 !== $this->headings($prose->lines)) {
            $issues[] = $source->path . ': expected exactly one ATX level-one heading';
        }

        return $issues;
    }

    /**
     * The ATX level-one headings among the lines.
     *
     * @param array<int, string> $lines
     */
    private function headings(array $lines): int
    {
        return \count(array_filter($lines, static fn(string $line): bool => 1 === preg_match('~^ {0,3}#\s+\S~', $line)));
    }

    /** Whether the file or the folder a link names exists in the project. */
    private function leadsToAFile(string $root, MarkdownLink $link): bool
    {
        $base = realpath($root);
        $file = null === $link->file ? false : realpath($root . '/' . \dirname($link->path) . '/' . $link->file);

        return false !== $base && false !== $file && ($file === $base || str_starts_with($file, $base . DIRECTORY_SEPARATOR));
    }
}
