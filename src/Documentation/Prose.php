<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The lines of a Markdown text outside its fenced code blocks, by line number, and whether its last
 * fence is left open.
 *
 * @internal
 */
final readonly class Prose
{
    /** @param array<int, string> $lines */
    public function __construct(
        public array $lines,
        public bool $unclosed,
    ) {}

    /**
     * The inline links of the text, which is the one of the document at the path. A line with code or a backslash
     * gives none: it takes a whole Markdown parser to tell a link there from a quoted one.
     *
     * @return list<MarkdownLink>
     */
    public function links(string $path): array
    {
        $links = [];
        foreach ($this->lines as $number => $line) {
            if (str_contains($line, '`') || str_contains($line, '\\')) {
                continue;
            }
            preg_match_all('~(?<!!)\[[^\[\]]+\]\(([^\s()<>]+)\)~', $line, $matches);
            foreach ($matches[1] as $target) {
                $links[] = new MarkdownLink($path, $number, $target);
            }
        }

        return $links;
    }
}
