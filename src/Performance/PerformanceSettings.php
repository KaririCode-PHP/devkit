<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidPerformancePolicyException;

/**
 * Reads the `performance` entry of devkit.php for both performance gates, and refuses a key that neither of them knows.
 *
 * @internal
 */
final readonly class PerformanceSettings
{
    /** Every key the `performance` entry accepts. */
    public const array SETTINGS = ['disabled_rules', 'audit_baseline', 'benchmarks', 'modes', 'tolerance', 'instruction_baseline'];

    /** The longest path that a setting or a finding names. */
    public const int MAX_PATH_BYTES = 1024;

    /** @param array<array-key, mixed> $settings The `performance` entry, as written */
    public static function policy(array $settings): PerformancePolicy
    {
        self::checkKeys($settings);

        $rules = [];
        foreach (Decoded::stringList($settings['disabled_rules'] ?? []) ?? throw InvalidPerformancePolicyException::invalidDisabledRules() as $id) {
            $rules[$id] = PerformanceRule::tryFrom($id) ?? throw InvalidPerformancePolicyException::unknownRule($id);
        }
        ksort($rules, SORT_STRING);

        return new PerformancePolicy(array_values($rules), self::path($settings, 'audit_baseline'));
    }

    /**
     * Refuses a key of the `performance` entry that no command reads.
     *
     * @param array<array-key, mixed> $settings
     */
    public static function checkKeys(array $settings): void
    {
        foreach (array_keys($settings) as $key) {
            if (! \in_array($key, self::SETTINGS, true)) {
                throw InvalidPerformancePolicyException::unknownSetting($key);
            }
        }
    }

    /**
     * A file path setting: absent, or a string of 1 to 1024 bytes without a NUL byte.
     *
     * @param array<array-key, mixed> $settings
     */
    public static function path(array $settings, string $key): ?string
    {
        if (! isset($settings[$key])) {
            return null;
        }
        $value = Decoded::string($settings[$key]) ?? '';
        if ('' === $value || \strlen($value) > self::MAX_PATH_BYTES || str_contains($value, "\0")) {
            throw InvalidPerformancePolicyException::invalidPath($key);
        }

        return $value;
    }
}
