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
            if ('md' !== $extension && ! ('php' === $extension && ('example' === $source['role'] || str_starts_with($path, 'docs/')))) {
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
        $lines = explode("\n", $text);
        $fence = '';
        $php = false;
        $start = 0;
        $body = [];
        $examples = [];
        foreach ($lines as $index => $line) {
            if (1 === preg_match('~^ {0,3}(`{3,}|\x7e{3,})(.*)$~', rtrim($line, "\r"), $match)) {
                if ('' === $fence) {
                    $fence = $match[1];
                    $php = 'php' === strtolower(trim($match[2]));
                    $start = $index + 2;
                    $body = [];

                    continue;
                }
                if ($fence[0] === $match[1][0] && \strlen($match[1]) >= \strlen($fence) && '' === trim($match[2])) {
                    if ($php && [] !== $body) {
                        $examples[] = $this->entry($path, implode("\n", $body), $start, $index);
                    }
                    $fence = '';

                    continue;
                }
            }
            if ('' !== $fence && $php) {
                $body[] = $line;
            }
        }

        return $examples;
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
