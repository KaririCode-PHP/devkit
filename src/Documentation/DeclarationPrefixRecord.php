<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes what comes before a declaration, which a type, a method and any other member list alike.
 *
 * @internal
 */
final class DeclarationPrefixRecord
{
    /** @return array<string, mixed> */
    public static function fields(DeclarationPrefix $prefix): array
    {
        return [
            'modifiers' => array_map(static fn(Modifier $modifier): string => $modifier->value, $prefix->modifiers),
            'attributes' => $prefix->attributes,
            'phpDoc' => $prefix->phpDoc?->text,
            'internal' => $prefix->isInternal(),
        ];
    }
}
