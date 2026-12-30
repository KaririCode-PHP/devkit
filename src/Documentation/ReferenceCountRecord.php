<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes a counted reference as an edge of the namespace graph and of the component graph.
 *
 * @internal
 */
final class ReferenceCountRecord
{
    /** @return array<string, mixed> */
    public static function fields(ReferenceCount $count): array
    {
        return ['from' => $count->from, 'to' => $count->to, 'references' => $count->references];
    }
}
