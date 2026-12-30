<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidInstructionBaselineException;

/**
 * Reads the committed instruction baseline (schema 1.0). A count below one or a ratio that is not a fraction refuses the
 * file: no measurement leaves either.
 *
 * @internal
 */
final class InstructionBaselineReader
{
    /** @param array<array-key, mixed> $input */
    public static function read(array $input): InstructionBaseline
    {
        $phpVersion = Decoded::string($input['php_version'] ?? null);
        if (InstructionBaselineRecord::SCHEMA_VERSION !== ($input['schema_version'] ?? null) || null === $phpVersion) {
            throw InvalidInstructionBaselineException::invalidDocument();
        }
        $recorded = Decoded::map($input['lanes'] ?? null) ?? [];
        $lanes = [];
        foreach (array_keys($recorded) as $key) {
            $lanes[$key] = self::lane($recorded[$key]) ?? throw InvalidInstructionBaselineException::invalidLane($key);
        }

        return new InstructionBaseline($phpVersion, $lanes);
    }

    private static function lane(mixed $value): ?BaselineLane
    {
        $fields = Decoded::map($value) ?? [];
        $instructions = Decoded::int($fields['instructions'] ?? null) ?? 0;
        $ratio = $fields['ratio'] ?? null;
        if ($instructions < 1 || (null !== $ratio && (! \is_float($ratio) || $ratio <= 0.0))) {
            return null;
        }

        return new BaselineLane($instructions, $ratio);
    }
}
