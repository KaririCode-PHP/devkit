<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Decoded;

/**
 * The part of the `performance` entry of devkit.php that `kcode perf:audit` reads: the rules it
 * leaves out and the baseline of accepted findings. BenchmarkPlan reads the rest.
 */
final readonly class PerformancePolicy
{
    /** Every key the `performance` entry accepts. */
    public const array SETTINGS = ['disabled_rules', 'audit_baseline', 'benchmarks', 'modes', 'tolerance', 'instruction_baseline'];

    /** @param list<PerformanceRule> $disabledRules */
    public function __construct(
        public array $disabledRules = [],
        public ?string $baseline = null,
    ) {}

    /** @param array<array-key, mixed> $settings The `performance` entry, as written */
    public static function fromArray(array $settings): self
    {
        self::checkKeys($settings);

        $rules = [];
        foreach (Decoded::stringList($settings['disabled_rules'] ?? []) ?? throw new InvalidArgumentException('performance.disabled_rules: expected a list of rule IDs.') as $id) {
            $rules[$id] = PerformanceRule::tryFrom($id) ?? throw new InvalidArgumentException('performance.disabled_rules: unknown rule ' . $id . '.');
        }
        ksort($rules, SORT_STRING);

        return new self(array_values($rules), self::path($settings, 'audit_baseline'));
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
                throw new InvalidArgumentException('performance: unknown setting ' . $key . '; expected ' . implode(', ', self::SETTINGS) . '.');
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
        if ('' === $value || \strlen($value) > 1024 || str_contains($value, "\0")) {
            throw new InvalidArgumentException('performance.' . $key . ': expected a file path.');
        }

        return $value;
    }

    public function isDisabled(PerformanceRule $rule): bool
    {
        return \in_array($rule, $this->disabledRules, true);
    }
}
