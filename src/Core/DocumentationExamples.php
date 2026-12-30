<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\Example;
use KaririCode\Devkit\Documentation\ExampleSyntax;
use KaririCode\Devkit\Documentation\SourceFolder;
use KaririCode\Devkit\Exception\UnreadableDocumentationSourceException;
use KaririCode\Devkit\ValueObject\Sha256;
use ParseError;
use PhpToken;

/**
 * Lists the PHP examples of a project's documentation, each with the digest of its code and whether it parses. An
 * example is a whole PHP file of docs/ or examples/, or a `php` fence of a Markdown source. None of them is run.
 *
 * @internal
 */
final readonly class DocumentationExamples
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    /** @return list<Example> The examples in the order of their sources and lines */
    public function extract(string $root): array
    {
        $examples = [];
        foreach ($this->inventory->discover($root)->sources as $source) {
            $path = $source->path;
            $program = $source->isPhp() && \in_array($source->folder(), [SourceFolder::Documents, SourceFolder::Examples], true);
            if (! $program && ! $source->isMarkdown()) {
                continue;
            }

            $bytes = @file_get_contents($root . '/' . $path);
            if (false === $bytes || ! $source->matches($bytes)) {
                throw UnreadableDocumentationSourceException::exampleUnreadable($path);
            }

            if ($program) {
                $examples[] = $this->example($path, $bytes, 1, substr_count($bytes, "\n") + 1);
            } else {
                array_push($examples, ...$this->fenced($path, $bytes));
            }
        }

        return $examples;
    }

    /** @return list<Example> */
    private function fenced(string $path, string $text): array
    {
        $examples = [];
        foreach (MarkdownFences::blocks(explode("\n", $text)) as $block) {
            if ('php' === strtolower(trim($block->info)) && [] !== $block->body) {
                $examples[] = $this->example($path, implode("\n", $block->body), $block->start, $block->end);
            }
        }

        return $examples;
    }

    private function example(string $path, string $bytes, int $start, int $end): Example
    {
        return new Example($path, $start, $end, Sha256::of($bytes), $this->syntax($bytes));
    }

    private function syntax(string $bytes): ExampleSyntax
    {
        if (1 !== preg_match('~^\s*<\?php(?:\s|$)~i', $bytes)) {
            return ExampleSyntax::Fragment;
        }

        try {
            PhpToken::tokenize($bytes, TOKEN_PARSE);
        } catch (ParseError) {
            return ExampleSyntax::Invalid;
        }

        return ExampleSyntax::Parsed;
    }
}
