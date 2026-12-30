<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Exception\InvalidPerformanceFindingException;
use KaririCode\Devkit\ValueObject\Sha256;
use KaririCode\Devkit\ValueObject\ToolVersion;

/**
 * Reads a finding from the record that the performance scanner printed for it. A record with a field too many, too few
 * or out of form is refused.
 *
 * @internal
 */
final class PerformanceFindingReader
{
    private const array KEYS = ['line', 'occurrence', 'provider', 'provider_sha256', 'provider_version', 'rule', 'schema_version', 'subject'];

    /** @param array<array-key, mixed> $input A record the scanner printed */
    public static function read(array $input): PerformanceFinding
    {
        ksort($input, SORT_STRING);
        if (array_keys($input) !== self::KEYS || PerformanceFindingRecord::SCHEMA_VERSION !== $input['schema_version'] || PerformanceFindingRecord::PROVIDER !== $input['provider']) {
            throw InvalidPerformanceFindingException::invalidEnvelope();
        }

        return new PerformanceFinding(
            PerformanceRule::tryFrom(\is_string($input['rule']) ? $input['rule'] : '') ?? throw InvalidPerformanceFindingException::unknownRule(),
            \is_string($input['subject']) ? $input['subject'] : throw InvalidPerformanceFindingException::invalidFile(),
            self::position($input['line']),
            self::position($input['occurrence']),
            ToolVersion::tryFrom(self::text($input['provider_version'])) ?? throw InvalidPerformanceFindingException::invalidField(),
            Sha256::tryFrom(self::text($input['provider_sha256'])) ?? throw InvalidPerformanceFindingException::invalidField(),
        );
    }

    private static function position(mixed $value): int
    {
        return \is_int($value) ? $value : throw InvalidPerformanceFindingException::invalidPosition();
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : throw InvalidPerformanceFindingException::invalidField();
    }
}
