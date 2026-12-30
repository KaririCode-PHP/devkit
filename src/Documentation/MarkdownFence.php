<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A Markdown line that opens or closes a code block: its run of backticks or tildes, and the info string
 * after it.
 *
 * @internal
 */
final readonly class MarkdownFence
{
    public function __construct(
        public string $marker,
        public string $info,
    ) {}

    /** The fence a line is, or null: a run of three or more marks, indented by at most three spaces. */
    public static function ofLine(string $line): ?self
    {
        return 1 === preg_match('~^ {0,3}(`{3,}|\x7e{3,})(.*)$~', rtrim($line, "\r"), $match) ? new self($match[1], $match[2]) : null;
    }

    /** Whether this fence closes the open one: the same character, at least as long, and no info string. */
    public function closes(self $open): bool
    {
        return $open->marker[0] === $this->marker[0] && \strlen($this->marker) >= \strlen($open->marker) && '' === trim($this->info);
    }
}
