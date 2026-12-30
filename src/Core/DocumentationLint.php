<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\LintReport;
use KaririCode\Devkit\Exception\UnreadableDocumentationSourceException;

/**
 * Deliberately bounded Markdown checks, independent of a rendering engine.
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
            if ('md' !== $source->extension()) {
                continue;
            }

            $text = file_get_contents($root . '/' . $source->path);
            if (false === $text || ! $source->matches($text)) {
                throw UnreadableDocumentationSourceException::markdownUnreadable($source->path);
            }

            ++$checked;
            array_push($issues, ...$this->documentIssues($root, $source->path, $text));
        }

        return new LintReport($checked, $issues);
    }

    /** @return list<string> */
    private function documentIssues(string $root, string $path, string $text): array
    {
        $lines = preg_split('~\R~', $text);
        if (false === $lines) {
            throw UnreadableDocumentationSourceException::markdownCannotBeSplit($path);
        }

        $prose = MarkdownFences::prose($lines);
        $issues = [];
        foreach ($prose->lines as $number => $line) {
            array_push($issues, ...$this->linkIssues($root, $path, $line, $number));
        }
        if ($prose->unclosed) {
            $issues[] = $path . ': unclosed fenced code block';
        }
        if (\in_array($path, ['README.md', 'README.pt-br.md'], true) && 1 !== $this->headings($prose->lines)) {
            $issues[] = $path . ': expected exactly one ATX level-one heading';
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

    /** @return list<string> */
    private function linkIssues(string $root, string $path, string $line, int $number): array
    {
        // Inline code, escaped syntax, complex destinations and HTML are not
        // interpreted by this limited checker; use a full parser at publication.
        if (str_contains($line, \chr(96)) || str_contains($line, '\\')) {
            return [];
        }
        preg_match_all('~(?<!!)\[[^\[\]]+\]\(([^\s()<>]+)\)~', $line, $matches);
        $issues = [];
        foreach ($matches[1] as $target) {
            $local = explode('#', $target, 2)[0];
            if ('' === $local || str_starts_with($local, '/') || str_contains($local, '?') || 1 === preg_match('~^[a-z][a-z0-9+.-]*:~i', $local)) {
                continue;
            }
            if (! $this->localFileExists($root, $path, rawurldecode($local))) {
                $issues[] = $path . ':' . $number . ': missing or external local link: ' . $target;
            }
        }

        return $issues;
    }

    private function localFileExists(string $root, string $path, string $target): bool
    {
        if (str_contains($target, "\0") || str_contains($target, '\\')) {
            return false;
        }
        $resolved = realpath($root . '/' . \dirname($path) . '/' . $target);
        if (false === $resolved) {
            return false;
        }
        $base = realpath($root);
        if (false === $base) {
            return false;
        }

        return $resolved === $base || str_starts_with($resolved, $base . DIRECTORY_SEPARATOR);
    }
}
