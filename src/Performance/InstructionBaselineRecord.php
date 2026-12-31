<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Writes an instruction baseline as the file that `--update-baseline` saves (schema 1.0), its lanes in byte order.
 *
 * @internal
 */
final class InstructionBaselineRecord
{
    public const string SCHEMA_VERSION = '1.0';

    /** @return array<string, mixed> */
    public static function fields(InstructionBaseline $baseline): array
    {
        $lanes = array_map(static fn(BaselineLane $lane): array => ['instructions' => $lane->instructions, 'ratio' => $lane->ratio], $baseline->lanes);
        ksort($lanes, SORT_STRING);

        return ['schema_version' => self::SCHEMA_VERSION, 'php_version' => $baseline->phpVersion, 'lanes' => $lanes];
    }
}
