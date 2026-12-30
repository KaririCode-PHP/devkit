<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The target of an inline Markdown link, with the document and the line that hold it.
 *
 * @internal
 */
final readonly class MarkdownLink
{
    public function __construct(
        public string $path,
        public int $line,
        public string $target,
    ) {}
}
