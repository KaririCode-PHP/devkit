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
}
