<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes a property, a constant or an enum case, with its hooks, as `docs:extract` lists it.
 *
 * @internal
 */
final class MemberRecord
{
    /** @return array<string, mixed> */
    public static function fields(Member $member): array
    {
        return [
            'kind' => $member->kind->value,
            'name' => $member->name,
            'line' => $member->line,
            'type' => $member->type,
            ...DeclarationPrefixRecord::fields($member->prefix),
            'hasValue' => null !== $member->value,
            'valueExpression' => $member->value,
            'declaration' => $member->declaration,
            'hooks' => $member->hookBlock,
            'hookDetails' => array_map(self::hook(...), $member->hooks),
        ];
    }

    /** @return array<string, mixed> */
    private static function hook(PropertyHook $hook): array
    {
        return [
            'kind' => $hook->kind->value,
            'signature' => $hook->signature,
            'bodyKind' => $hook->body->value,
            'final' => $hook->final,
            'returnsByReference' => $hook->returnsByReference,
        ];
    }
}
