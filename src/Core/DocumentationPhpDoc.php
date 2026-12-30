<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\PhpDoc;
use KaririCode\Devkit\Documentation\PhpDocTag;

/**
 * Reads a docblock: its text, and the tags that start its lines. What a tag says of a type is not interpreted.
 *
 * @internal
 */
final class DocumentationPhpDoc
{
    public function read(string $text): PhpDoc
    {
        return new PhpDoc($text, $this->tags($text));
    }

    /** @return list<PhpDocTag> */
    private function tags(string $text): array
    {
        $tags = [];
        foreach (TextLines::of(substr($text, \strlen('/**'), -\strlen('*/'))) as $line) {
            $line = ltrim(trim($line), "* \t");
            if (1 === preg_match('/^@([a-zA-Z][a-zA-Z0-9_-]*)(?:\s+(.*))?$/D', $line, $match)) {
                $tags[] = new PhpDocTag(strtolower($match[1]), trim($match[2] ?? ''));
            }
        }

        return $tags;
    }
}
