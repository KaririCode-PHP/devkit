<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * The closed fenced code blocks of a Markdown text (CommonMark: a run of three or more backticks or
 * tildes, indented by at most three spaces). An unclosed block is not returned, and a fence-like line
 * that does not close the open block belongs to its body.
 *
 * @internal
 */
final class MarkdownFences
{
    /**
     * @param list<string> $lines
     * @return list<array{info: string, start: int, end: int, body: list<string>}> The info string of the
     *     opening fence, the first and last line numbers of the body (1-based; the end is the closing fence's
     *     line minus one), and its lines
     */
    public static function blocks(array $lines): array
    {
        $blocks = [];
        $open = null;
        foreach ($lines as $index => $line) {
            $fence = 1 === preg_match('~^ {0,3}(`{3,}|\x7e{3,})(.*)$~', rtrim($line, "\r"), $match) ? ['marker' => $match[1], 'info' => $match[2]] : null;
            if (null === $open) {
                $open = null === $fence ? null : [...$fence, 'start' => $index + 2, 'body' => []];
            } elseif (null !== $fence && self::closes($open['marker'], $fence['marker'], $fence['info'])) {
                $blocks[] = ['info' => $open['info'], 'start' => $open['start'], 'end' => $index, 'body' => $open['body']];
                $open = null;
            } else {
                $open['body'][] = $line;
            }
        }

        return $blocks;
    }

    /** The language of an info string: its first word, in lower case ("php" for "PHP title=x"). */
    public static function language(string $info): string
    {
        return strtolower(explode(' ', trim($info), 2)[0]);
    }

    /** Whether a fence line closes the open fence: the same character, at least as long, and no info string. */
    private static function closes(string $open, string $marker, string $info): bool
    {
        return $open[0] === $marker[0] && \strlen($marker) >= \strlen($open) && '' === trim($info);
    }
}
