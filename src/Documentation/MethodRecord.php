<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes a method and its parameters as `docs:extract` lists them.
 *
 * @internal
 */
final class MethodRecord
{
    /** @return array<string, mixed> */
    public static function fields(Method $method): array
    {
        return [
            'name' => $method->name,
            'line' => $method->line,
            'visibility' => $method->prefix->visibility()->value,
            'signature' => $method->signature,
            'parameters' => $method->parameterList,
            'parameterDetails' => array_map(self::parameter(...), $method->parameters),
            'returnType' => $method->returnType,
            'returnsByReference' => $method->returnsByReference,
            ...DeclarationPrefixRecord::fields($method->prefix),
        ];
    }

    /** @return array<string, mixed> */
    private static function parameter(Parameter $parameter): array
    {
        return [
            'name' => $parameter->name,
            'position' => $parameter->position,
            'line' => $parameter->line,
            'type' => $parameter->type,
            'byReference' => $parameter->byReference,
            'variadic' => $parameter->variadic,
            'hasDefault' => null !== $parameter->default,
            'defaultExpression' => $parameter->default,
            'modifiers' => array_map(static fn(Modifier $modifier): string => $modifier->value, $parameter->modifiers),
            'attributes' => $parameter->attributes,
            'promoted' => [] !== $parameter->modifiers,
        ];
    }
}
