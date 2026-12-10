<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use ParseError;
use PhpToken;
use RuntimeException;

/** Index PHP examples without running them. */
final readonly class DocumentationExamples
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory())
    {
    }

    /** @return array{schemaVersion: string, examples: list<array{path: string, startLine: int, endLine: int, sha256: string, syntax: string}>} */
    public function extract(string $root): array
    {
        $examples = [];
        foreach ($this->inventory->discover($root)['sources'] as $source) {
            $path = $source['path'];
            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if ('md' !== $extension && ('php' !== $extension || 'example' !== $source['role'] && ! str_starts_with($path, 'docs/'))) {
                continue;
            }

            $bytes = file_get_contents($root . '/' . $path);
            if (false === $bytes || hash('sha256', $bytes) !== $source['sha256']) {
                throw new RuntimeException('Cannot read stable example source: ' . $path);
            }

            if ('md' === $extension) {
                array_push($examples, ...$this->fenced($path, $bytes));
            } else {
                $examples[] = $this->entry($path, $bytes, 1, substr_count($bytes, "\n") + 1);
            }
        }

        return ['schemaVersion' => '1.0', 'examples' => $examples];
    }

    /** @return list<array{path: string, startLine: int, endLine: int, sha256: string, syntax: string}> */
    private function fenced(string $path, string $text): array
    {
        $examples = [];
        foreach ($this->blocks(explode("\n", $text)) as $block) {
            if ('php' === strtolower(trim($block['info'])) && [] !== $block['body']) {
                $examples[] = $this->entry($path, implode("\n", $block['body']), $block['start'], $block['end']);
            }
        }

        return $examples;
    }

    /**
     * The closed fenced code blocks, in order: the info string of the opening fence, the
     * first and last line numbers of the body, and its lines. A fence-like line that does
     * not close the open block belongs to its body.
     *
     * @param list<string> $lines
     * @return list<array{info: string, start: int, end: int, body: list<string>}>
     */
    private function blocks(array $lines): array
    {
        $blocks = [];
        $open = null;
        foreach ($lines as $index => $line) {
            $fence = 1 === preg_match('~^ {0,3}(`{3,}|\x7e{3,})(.*)$~', rtrim($line, "\r"), $match) ? ['marker' => $match[1], 'info' => $match[2]] : null;
            if (null === $open) {
                $open = null === $fence ? null : [...$fence, 'start' => $index + 2, 'body' => []];
            } elseif (null !== $fence && $this->closes($open['marker'], $fence['marker'], $fence['info'])) {
                $blocks[] = ['info' => $open['info'], 'start' => $open['start'], 'end' => $index, 'body' => $open['body']];
                $open = null;
            } else {
                $open['body'][] = $line;
            }
        }

        return $blocks;
    }

    /** Whether a fence line closes the open fence: the same character, at least as long, and no info string. */
    private function closes(string $open, string $marker, string $info): bool
    {
        return $open[0] === $marker[0] && \strlen($marker) >= \strlen($open) && '' === trim($info);
    }

    /** @return array{path: string, startLine: int, endLine: int, sha256: string, syntax: string} */
    private function entry(string $path, string $bytes, int $start, int $end): array
    {
        return [
            'path' => $path,
            'startLine' => $start,
            'endLine' => $end,
            'sha256' => hash('sha256', $bytes),
            'syntax' => $this->syntax($bytes),
        ];
    }

    private function syntax(string $bytes): string
    {
        if (1 !== preg_match('~^\s*<\?php(?:\s|$)~i', $bytes)) {
            return 'fragment';
        }

        try {
            PhpToken::tokenize($bytes, TOKEN_PARSE);
        } catch (ParseError) {
            return 'invalid';
        }

        return 'parsed';
    }
}
