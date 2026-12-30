<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\UnreadableDocumentationSourceException;

/**
 * Deliberately bounded Markdown checks, independent of a rendering engine.
 *
 * @internal
 */
final readonly class DocumentationLint
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    /** @return array{schemaVersion: string, checked: int, issues: list<string>} */
    public function check(string $root): array
    {
        $report = $this->inventory->discover($root);
        $issues = [];
        $checked = 0;
        foreach ($report['sources'] as $source) {
            $path = $source['path'];
            if ('md' !== strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
                continue;
            }

            $text = file_get_contents($root . '/' . $path);
            if (false === $text || hash('sha256', $text) !== $source['sha256']) {
                throw UnreadableDocumentationSourceException::markdownUnreadable($path);
            }

            ++$checked;
            array_push($issues, ...$this->documentIssues($root, $path, $text));
        }

        return ['schemaVersion' => '1.0', 'checked' => $checked, 'issues' => $issues];
    }

    /** @return list<string> */
    private function documentIssues(string $root, string $path, string $text): array
    {
        $lines = preg_split('~\R~', $text);
        if (false === $lines) {
            throw UnreadableDocumentationSourceException::markdownCannotBeSplit($path);
        }

        $prose = $this->prose($lines);
        $issues = [];
        foreach ($prose['lines'] as $number => $line) {
            array_push($issues, ...$this->linkIssues($root, $path, $line, $number));
        }
        if ($prose['unclosed']) {
            $issues[] = $path . ': unclosed fenced code block';
        }
        if (\in_array($path, ['README.md', 'README.pt-br.md'], true) && 1 !== $this->headings($prose['lines'])) {
            $issues[] = $path . ': expected exactly one ATX level-one heading';
        }

        return $issues;
    }

    /**
     * The lines outside fenced code blocks, by line number, and whether the last fence is
     * left open.
     *
     * @param list<string> $lines
     * @return array{lines: array<int, string>, unclosed: bool}
     */
    private function prose(array $lines): array
    {
        $prose = [];
        $fence = '';
        foreach ($lines as $index => $line) {
            if (1 === preg_match('~^ {0,3}(' . \chr(96) . '{3,}|\\x7e{3,})(.*)$~', $line, $match)) {
                $fence = $this->fence($fence, $match[1], $match[2]);

                continue;
            }
            if ('' === $fence) {
                $prose[$index + 1] = $line;
            }
        }

        return ['lines' => $prose, 'unclosed' => '' !== $fence];
    }

    /**
     * The fence that is open after a fence line. The line opens a fence when none is open,
     * and closes the open one when it repeats its character at least as many times and
     * carries no info string.
     */
    private function fence(string $open, string $marker, string $info): string
    {
        if ('' === $open) {
            return $marker;
        }

        return $open[0] === $marker[0] && \strlen($marker) >= \strlen($open) && '' === trim($info) ? '' : $open;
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
