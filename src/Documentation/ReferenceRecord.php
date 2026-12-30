<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes a reference for the inspection of an export and for the federation of several.
 *
 * @internal
 */
final class ReferenceRecord
{
    /** @return array<string, mixed> */
    public static function fields(Reference $reference): array
    {
        return [
            'from' => $reference->from,
            'to' => $reference->to,
            'relation' => $reference->relation,
            'status' => $reference->status->value,
            'path' => $reference->path,
            'line' => $reference->line,
        ];
    }
}
