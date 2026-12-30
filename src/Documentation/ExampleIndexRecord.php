<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the examples of a project as the document of `docs:examples` (schema 1.0).
 *
 * @internal
 */
final class ExampleIndexRecord
{
    /**
     * @param list<Example> $examples
     *
     * @return array<string, mixed>
     */
    public static function fields(array $examples): array
    {
        return ['schemaVersion' => '1.0', 'examples' => array_map(ExampleRecord::fields(...), $examples)];
    }
}
