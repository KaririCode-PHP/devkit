<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes one end of a traceability link, which the links, their coverage and the lists of what can be
 * linked publish alike.
 *
 * @internal
 */
final class EndpointRecord
{
    /** @return array<string, mixed> */
    public static function fields(Endpoint $endpoint): array
    {
        return [
            'kind' => $endpoint->kind->value,
            'id' => $endpoint->id,
            'path' => $endpoint->path,
            'line' => $endpoint->line,
            'sha256' => $endpoint->sha256->digits,
            'role' => $endpoint->role->value,
        ];
    }
}
