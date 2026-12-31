<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * An inline link of a Markdown document: where it is written, and the file and the anchor it leads to.
 *
 * @internal
 */
final readonly class MarkdownLink
{
    /** Whether the link stays in the project: its target is no site, no absolute path and no query. */
    public bool $isLocal;

    /**
     * The decoded path of the file, from the folder of the document. It is empty for the document itself, and null
     * when it holds a backslash or a null byte, which no file of a project has in its name.
     */
    public ?string $file;

    /** The decoded name of the anchor, empty for a link to a whole file. */
    public string $anchor;

    public function __construct(
        public string $path,
        public int $line,
        public string $target,
    ) {
        $parts = explode('#', $target, 2);
        $file = rawurldecode($parts[0]);
        $this->isLocal = ! str_starts_with($parts[0], '/') && ! str_contains($parts[0], '?') && 1 !== preg_match('~\A[a-z][a-z0-9+.-]*:~i', $parts[0]);
        $this->file = str_contains($file, "\0") || str_contains($file, '\\') ? null : $file;
        $this->anchor = rawurldecode($parts[1] ?? '');
    }
}
