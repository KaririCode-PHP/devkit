<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Projects an instruction baseline into the file `--update-baseline` writes (schema 1.0), its lanes in byte order.
 *
 * @internal
 */
final class InstructionBaselineRecord
{
    /** @return array<string, mixed> */
    public static function fields(InstructionBaseline $baseline): array
    {
        $lanes = array_map(static fn(BaselineLane $lane): array => ['instructions' => $lane->instructions, 'ratio' => $lane->ratio], $baseline->lanes);
        ksort($lanes, SORT_STRING);

        return ['schema_version' => '1.0', 'php_version' => $baseline->phpVersion, 'lanes' => $lanes];
    }
}
