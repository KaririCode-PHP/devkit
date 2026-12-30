<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Exception\InvalidPerformanceFindingException;

/**
 * Decodes the versioned performance scanner record at the interchange boundary.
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
        if (array_keys($input) !== self::KEYS || '1.0' !== $input['schema_version'] || 'devkit-perf-audit' !== $input['provider']) {
            throw InvalidPerformanceFindingException::invalidEnvelope();
        }

        return new PerformanceFinding(
            PerformanceRule::tryFrom(\is_string($input['rule']) ? $input['rule'] : '') ?? throw InvalidPerformanceFindingException::unknownRule(),
            \is_string($input['subject']) ? $input['subject'] : throw InvalidPerformanceFindingException::invalidFile(),
            self::position($input['line']),
            self::position($input['occurrence']),
            self::text($input['provider_version']),
            self::text($input['provider_sha256']),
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
