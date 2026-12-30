<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Inventory line-oriented PHPDoc tags without interpreting type expressions.
 *
 * @internal
 *
 * @phpstan-type Tag array{name: string, value: string}
 */
final class DocumentationPhpDoc
{
    /** @return list<Tag> */
    public function tags(?string $doc): array
    {
        if (null === $doc) {
            return [];
        }

        $body = substr($doc, 3, -2);
        $lines = preg_split('/\R/', $body);
        if (false === $lines) {
            return [];
        }
        $tags = [];
        foreach ($lines as $line) {
            $line = ltrim(trim($line), "* \t");
            if (1 === preg_match('/^@([a-zA-Z][a-zA-Z0-9_-]*)(?:\s+(.*))?$/D', $line, $match)) {
                $tags[] = ['name' => strtolower($match[1]), 'value' => trim($match[2] ?? '')];
            }
        }

        return $tags;
    }
}
