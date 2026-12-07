<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use RuntimeException;

/**
 * Validate simple local Markdown fragments using a bounded ASCII anchor profile.
 */
final readonly class DocumentationReferences
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory())
    {
    }

    /** @return array{schemaVersion: string, checked: int, skipped: int, issues: list<string>} */
    public function check(string $root): array
    {
        $documents = [];
        foreach ($this->inventory->discover($root)['sources'] as $source) {
            $path = $source['path'];
            if ('md' !== strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
                continue;
            }
            $text = file_get_contents($root . '/' . $path);
            if (false === $text || hash('sha256', $text) !== $source['sha256']) {
                throw new RuntimeException('Cannot read stable Markdown source: ' . $path);
            }
            $documents[$path] = $this->lines($text);
        }

        $anchors = [];
        foreach ($documents as $path => $lines) {
            $anchors[$path] = $this->anchors($lines);
        }

        $checked = 0;
        $skipped = 0;
        $issues = [];
        foreach ($documents as $path => $lines) {
            foreach ($lines as $number => $line) {
                if (str_contains($line, \chr(96)) || str_contains($line, '\\')) {
                    continue;
                }
                preg_match_all('~(?<!!)\[[^\[\]]+\]\(([^\s()<>]+)\)~', $line, $matches);
                foreach ($matches[1] as $target) {
                    $parts = explode('#', $target, 2);
                    if (! isset($parts[1]) || '' === $parts[1]) {
                        continue;
                    }
                    $file = $parts[0];
                    $fragment = rawurldecode($parts[1]);
                    if (str_starts_with($file, '/') || str_contains($file, '?') || 1 === preg_match('~^[a-z][a-z0-9+.-]*:~i', $file) || 1 !== preg_match('~^[a-z0-9_-]+$~D', $fragment)) {
                        ++$skipped;

                        continue;
                    }
                    $destination = '' === $file ? $path : $this->relative($path, rawurldecode($file));
                    if (null === $destination || ! isset($anchors[$destination]) || null === $anchors[$destination]) {
                        ++$skipped;

                        continue;
                    }
                    ++$checked;
                    if (! isset($anchors[$destination][$fragment])) {
                        $issues[] = $path . ':' . $number . ': missing Markdown anchor: ' . $target;
                    }
                }
            }
        }

        return ['schemaVersion' => '1.0', 'checked' => $checked, 'skipped' => $skipped, 'issues' => $issues];
    }

    /** @return array<int, string> */
    private function lines(string $text): array
    {
        $lines = [];
        $fence = '';
        foreach (explode("\n", $text) as $index => $line) {
            $line = rtrim($line, "\r");
            if (1 === preg_match('~^ {0,3}(' . \chr(96) . '{3,}|\x7e{3,})(.*)$~', $line, $match)) {
                if ('' === $fence) {
                    $fence = $match[1];
                } elseif ($fence[0] === $match[1][0] && \strlen($match[1]) >= \strlen($fence) && '' === trim($match[2])) {
                    $fence = '';
                }

                continue;
            }
            if ('' === $fence) {
                $lines[$index + 1] = $line;
            }
        }

        return $lines;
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
