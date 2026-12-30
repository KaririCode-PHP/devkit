<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes one declaration, with everything its source says of it, as `docs:extract` lists it.
 *
 * @internal
 */
final class SymbolRecord
{
    /** @return array<string, mixed> */
    public static function fields(Symbol $symbol): array
    {
        return [
            'name' => $symbol->name,
            'kind' => $symbol->kind->value,
            'path' => $symbol->source->path,
            'line' => $symbol->line,
            'sha256' => $symbol->source->sha256->digits,
            ...DeclarationPrefixRecord::fields($symbol->prefix),
            'methods' => array_map(MethodRecord::fields(...), $symbol->methods),
            'members' => array_map(MemberRecord::fields(...), $symbol->members),
            'relationships' => self::declared($symbol->relationships),
            'resolvedRelationships' => self::resolved($symbol->resolved),
            'namespaceContext' => ['namespace' => $symbol->context->namespace, 'imports' => $symbol->context->imports],
            'typeResolutions' => TypeResolutionsRecord::fields($symbol->types),
            'phpDocTags' => [
                'type' => self::tags($symbol->prefix),
                'methods' => array_map(static fn(Method $method): array => self::tags($method->prefix), $symbol->methods),
                'members' => array_map(static fn(Member $member): array => self::tags($member->prefix), $symbol->members),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function declared(Relationships $relationships): array
    {
        return [
            'extends' => $relationships->extends,
            'implements' => $relationships->implements,
            'traitUses' => array_map(static fn(TraitUse $use): array => ['names' => $use->names, 'line' => $use->line, 'adaptations' => $use->adaptations], $relationships->traitUses),
            'backingType' => $relationships->backingType,
        ];
    }

    /** @return array<string, mixed> The relationships that name another declaration */
    private static function resolved(Relationships $relationships): array
    {
        return [
            'extends' => $relationships->extends,
            'implements' => $relationships->implements,
            'traitUses' => array_map(static fn(TraitUse $use): array => $use->names, $relationships->traitUses),
        ];
    }

    /** @return list<array<string, string>> */
    private static function tags(DeclarationPrefix $prefix): array
    {
        return array_map(static fn(PhpDocTag $tag): array => ['name' => $tag->name, 'value' => $tag->value], $prefix->phpDoc->tags ?? []);
    }
}
