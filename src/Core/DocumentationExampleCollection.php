<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\CodeExample;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceFolder;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\Exception\UnreadableDocumentationSourceException;
use PhpToken;

use const T_DOC_COMMENT;

/**
 * Collects the PHP examples that the KaririCode Specification (§17.3) asks a project to run. They are the `php` fences
 * of README.md, of its translation README.pt-br.md and of the Markdown under docs/, decision records excepted (a record
 * keeps the code of the decision it records, and is not edited once accepted), and the `php` fences inside the
 * docblocks of src/. An example whose code starts with `// illustrative` is a sketch, not run; a reason may follow the
 * marker.
 *
 * Nothing is executed here: the bytes are read from the working tree, and a source whose bytes changed since the
 * inventory hashed them is refused.
 *
 * @internal
 */
final readonly class DocumentationExampleCollection
{
    public const string ILLUSTRATIVE = '// illustrative';

    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    /** @return list<CodeExample> The examples of a project, in the order of their sources and lines */
    public function collect(string $root): array
    {
        $examples = [];
        foreach ($this->inventory->discover($root)->sources as $source) {
            $document = $this->isDocument($source);
            if (! $document && SourceRole::Implementation !== $source->role) {
                continue;
            }

            $bytes = @file_get_contents($root . '/' . $source->path);
            if (false === $bytes || ! $source->matches($bytes)) {
                throw UnreadableDocumentationSourceException::exampleUnreadable($source->path);
            }

            array_push($examples, ...$document ? $this->fenced($source->path, explode("\n", $bytes), 1) : $this->docblocks($source->path, $bytes));
        }

        return $examples;
    }

    /** Whether a source is Markdown whose fences the Specification asks to run. */
    private function isDocument(Source $source): bool
    {
        if (! $source->isMarkdown()) {
            return false;
        }

        return match ($source->role) {
            SourceRole::Overview, SourceRole::Translation => true,
            SourceRole::Decision => false,
            default => SourceFolder::Documents === $source->folder(),
        };
    }

    /**
     * The `php` fences of Markdown lines that start at the given line of their source.
     *
     * @param list<string> $lines
     * @return list<CodeExample>
     */
    private function fenced(string $path, array $lines, int $firstLine): array
    {
        $examples = [];
        foreach (MarkdownFences::blocks($lines) as $block) {
            if ('php' === MarkdownFences::language($block->info) && [] !== $block->body) {
                $code = implode("\n", $block->body);
                $examples[] = new CodeExample($path, $firstLine + $block->start - 1, $code, ! str_starts_with(ltrim($code), self::ILLUSTRATIVE));
            }
        }

        return $examples;
    }

    /**
     * The `php` fences of the docblocks of a PHP source, without the comment frame.
     *
     * @return list<CodeExample>
     */
    private function docblocks(string $path, string $bytes): array
    {
        $examples = [];
        foreach (PhpToken::tokenize($bytes) as $token) {
            if ($token->is(T_DOC_COMMENT) && str_contains($token->text, '```')) {
                $lines = array_map(
                    static fn(string $line): string => preg_replace('~^\s*(?:/\*\*|\*/|\*(?!/))\s?~', '', rtrim($line)) ?? $line,
                    explode("\n", $token->text),
                );
                array_push($examples, ...$this->fenced($path, $lines, $token->line));
            }
        }

        return $examples;
    }
}
