<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\UnreadableDocumentationSourceException;
use PhpToken;

use const T_DOC_COMMENT;

/**
 * The PHP examples that the KaririCode Specification (§17.3) asks a project to run: the `php` fences of
 * README.md, of its translation README.pt-br.md and of the Markdown under docs/, decision records excepted
 * (a record keeps the code of the decision it records, and is not edited once accepted), and the `php`
 * fences inside the docblocks of src/. An example whose code starts with `// illustrative` is a sketch, not
 * run; a reason may follow the marker.
 *
 * Nothing is executed here: the bytes are read from the working tree, and a source whose bytes changed
 * since the inventory hashed them is refused.
 *
 * @internal
 *
 * @phpstan-type Example array{path: string, line: int, code: string, runs: bool}
 */
final readonly class DocumentationExampleCollection
{
    public const string ILLUSTRATIVE = '// illustrative';

    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    /**
     * The examples of a project, in the order of their sources and lines. `line` is the first line of an
     * example's code in its source.
     *
     * @return list<Example>
     */
    public function collect(string $root): array
    {
        $examples = [];
        foreach ($this->inventory->discover($root)['sources'] as $source) {
            $kind = $this->kind($source['path'], $source['role']);
            if (null === $kind) {
                continue;
            }

            $bytes = file_get_contents($root . '/' . $source['path']);
            if (false === $bytes || hash('sha256', $bytes) !== $source['sha256']) {
                throw UnreadableDocumentationSourceException::exampleUnreadable($source['path']);
            }

            $found = 'markdown' === $kind ? $this->fenced(explode("\n", $bytes), 1) : $this->docblocks($bytes);
            foreach ($found as [$line, $code]) {
                $examples[] = ['path' => $source['path'], 'line' => $line, 'code' => $code, 'runs' => ! str_starts_with(ltrim($code), self::ILLUSTRATIVE)];
            }
        }

        return $examples;
    }

    /** Where a source's examples are: Markdown fences, docblock fences, or none. */
    private function kind(string $path, string $role): ?string
    {
        $markdown = str_ends_with(strtolower($path), '.md');

        return match (true) {
            $markdown && \in_array($role, ['overview', 'translation'], true) => 'markdown',
            $markdown && str_starts_with($path, 'docs/') && 'decision' !== $role => 'markdown',
            'implementation' === $role => 'docblock',
            default => null,
        };
    }

    /**
     * The `php` fences of Markdown lines that start at the given line of their source.
     *
     * @param list<string> $lines
     * @return list<array{int, string}> The first line of each example's code, and the code
     */
    private function fenced(array $lines, int $firstLine): array
    {
        $examples = [];
        foreach (MarkdownFences::blocks($lines) as $block) {
            if ('php' === MarkdownFences::language($block['info']) && [] !== $block['body']) {
                $examples[] = [$firstLine + $block['start'] - 1, implode("\n", $block['body'])];
            }
        }

        return $examples;
    }

    /**
     * The `php` fences of the docblocks of a PHP source, without the comment frame.
     *
     * @return list<array{int, string}>
     */
    private function docblocks(string $bytes): array
    {
        $examples = [];
        foreach (PhpToken::tokenize($bytes) as $token) {
            if ($token->is(T_DOC_COMMENT) && str_contains($token->text, '```')) {
                $lines = array_map(
                    static fn(string $line): string => preg_replace('~^\s*(?:/\*\*|\*/|\*(?!/))\s?~', '', rtrim($line)) ?? $line,
                    explode("\n", $token->text),
                );
                array_push($examples, ...$this->fenced($lines, $token->line));
            }
        }

        return $examples;
    }
}
