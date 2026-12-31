<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the hierarchy of one declaration as `docs:extract` lists it.
 *
 * @internal
 */
final class HierarchyRecord
{
    /** @return array<string, mixed> */
    public static function fields(Hierarchy $hierarchy): array
    {
        return [
            'name' => $hierarchy->name,
            'ancestors' => $hierarchy->ancestors,
            'interfaces' => $hierarchy->interfaces,
            'traits' => $hierarchy->traits,
            'issues' => array_map(self::issue(...), $hierarchy->issues),
            'complete' => [] === $hierarchy->issues,
        ];
    }

    /** @return array<string, string> */
    private static function issue(HierarchyIssue $issue): array
    {
        return ['from' => $issue->from, 'relation' => $issue->relation->value, 'target' => $issue->target, 'reason' => $issue->reason->value];
    }
}
