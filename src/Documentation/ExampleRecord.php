<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes one example as the documents of `docs:examples` and `docs:examples:verify` list it.
 *
 * @internal
 */
final class ExampleRecord
{
    /** @return array<string, mixed> */
    public static function fields(Example $example): array
    {
        return [
            'path' => $example->path,
            'startLine' => $example->startLine,
            'endLine' => $example->endLine,
            'sha256' => $example->sha256->digits,
            'syntax' => $example->syntax->value,
        ];
    }
}
