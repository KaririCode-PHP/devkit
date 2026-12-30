<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The language of a document, as the name of its file tells it and the portal publishes it.
 *
 * @internal
 */
enum Locale: string
{
    case English = 'en';
    case BrazilianPortuguese = 'pt-BR';

    /** The language that the path of a document names, or null when it names none. */
    public static function ofDocument(string $path): ?self
    {
        $name = strtolower($path);

        return match (true) {
            'README.md' === $path, str_ends_with($name, '.en.md') => self::English,
            str_ends_with($name, '.pt-br.md') => self::BrazilianPortuguese,
            default => null,
        };
    }
}
