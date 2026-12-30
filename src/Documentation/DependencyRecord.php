<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes one dependency as an edge of the declaration graph and as part of a boundary violation.
 *
 * @internal
 */
final class DependencyRecord
{
    /** @return array<string, mixed> */
    public static function fields(Dependency $dependency): array
    {
        return [
            'from' => $dependency->from,
            'to' => $dependency->to,
            'relation' => $dependency->relation->value,
            'path' => $dependency->path,
            'line' => $dependency->line,
            'member' => $dependency->member,
            'status' => $dependency->status->value,
        ];
    }
}
