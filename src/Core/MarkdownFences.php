<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\FencedBlock;
use KaririCode\Devkit\Documentation\MarkdownFence;
use KaririCode\Devkit\Documentation\Prose;

/**
 * Tells the fenced code blocks of a Markdown text from its prose (CommonMark: a fence is a run of three or
 * more backticks or tildes, indented by at most three spaces). A fence-like line that does not close the open
 * block belongs to its body.
 *
 * @internal
 */
final class MarkdownFences
{
    /**
     * The closed blocks of a text; a block that is never closed is not returned.
     *
     * @param list<string> $lines
     * @return list<FencedBlock>
     */
    public static function blocks(array $lines): array
    {
        $blocks = [];
        $open = null;
        $start = 0;
        $body = [];
        foreach ($lines as $index => $line) {
            $fence = MarkdownFence::ofLine($line);
            if (! $open instanceof MarkdownFence) {
                $open = $fence;
                $start = $index + 2;
                $body = [];
            } elseif ($fence instanceof MarkdownFence && $fence->closes($open)) {
                $blocks[] = new FencedBlock($open->info, $start, $index, $body);
                $open = null;
            } else {
                $body[] = $line;
            }
        }

        return $blocks;
    }

    /**
     * What a text holds outside its blocks; a block that is never closed takes the rest of the text.
     *
     * @param list<string> $lines
     */
    public static function prose(array $lines): Prose
    {
        $prose = [];
        $open = null;
        foreach ($lines as $index => $line) {
            $fence = MarkdownFence::ofLine($line);
            if (! $fence instanceof MarkdownFence && ! $open instanceof MarkdownFence) {
                $prose[$index + 1] = rtrim($line, "\r");
            } elseif (! $open instanceof MarkdownFence) {
                $open = $fence;
            } elseif ($fence instanceof MarkdownFence && $fence->closes($open)) {
                $open = null;
            }
        }

        return new Prose($prose, $open instanceof MarkdownFence);
    }

    /** The language of an info string: its first word, in lower case ("php" for "PHP title=x"). */
    public static function language(string $info): string
    {
        return strtolower(explode(' ', trim($info), 2)[0]);
    }
}
