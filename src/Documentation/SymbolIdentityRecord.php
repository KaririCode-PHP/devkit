<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the identity of a declaration for the inspection of an export and for the federation of several.
 *
 * @internal
 */
final class SymbolIdentityRecord
{
    /** @return array<string, mixed> */
    public static function fields(SymbolIdentity $symbol): array
    {
        return ['name' => $symbol->name, 'path' => $symbol->path, 'sha256' => $symbol->sha256->digits, 'line' => $symbol->line];
    }
}
