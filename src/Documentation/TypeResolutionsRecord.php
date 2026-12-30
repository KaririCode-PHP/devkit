<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the resolved types of the methods and members of one declaration as `docs:extract` lists them.
 *
 * @internal
 */
final class TypeResolutionsRecord
{
    /** @return array<string, mixed> */
    public static function fields(TypeResolutions $types): array
    {
        return [
            'methods' => array_map(self::method(...), $types->methods),
            'members' => array_map(self::type(...), $types->members),
        ];
    }

    /** @return array<string, mixed> */
    private static function method(MethodTypes $types): array
    {
        return ['returnType' => self::type($types->return), 'parameters' => array_map(self::type(...), $types->parameters)];
    }

    /** @return array<string, mixed>|null */
    private static function type(?TypeResolution $type): ?array
    {
        return $type instanceof TypeResolution ? ['expression' => $type->expression, 'atoms' => array_map(self::atom(...), $type->atoms), 'complete' => $type->complete] : null;
    }

    /** @return array<string, ?string> */
    private static function atom(TypeAtom $atom): array
    {
        return ['raw' => $atom->raw, 'kind' => $atom->kind->value, 'target' => $atom->target];
    }
}
