<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the properties, constants and enum cases one declaration has as `docs:extract` lists them.
 *
 * @internal
 */
final class MemberCompositionRecord
{
    /** @return array<string, mixed> */
    public static function fields(MemberComposition $composition): array
    {
        return [
            'name' => $composition->name,
            'members' => array_map(self::member(...), $composition->members),
            'issues' => array_map(static fn(MemberCompositionIssue $issue): string => $issue->reason->value . ': ' . $issue->target, $composition->issues),
            'complete' => [] === $composition->issues,
        ];
    }

    /** @return array<string, mixed> */
    private static function member(ComposedMember $member): array
    {
        return [
            'kind' => $member->member->kind->value,
            'name' => $member->member->name,
            'owner' => $member->owner->name,
            'path' => $member->owner->source->path,
            'sha256' => $member->owner->source->sha256->digits,
            'line' => $member->member->line,
            'visibility' => $member->member->prefix->visibility()->value,
            'origin' => $member->origin->value,
        ];
    }
}
