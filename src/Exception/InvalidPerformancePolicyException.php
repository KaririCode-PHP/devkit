<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Devkit\Performance\PerformanceSettings;

/**
 * The `performance` settings of a project have an unknown rule, an unknown key or the wrong shape.
 *
 * @internal
 */
final class InvalidPerformancePolicyException extends InvalidArgumentException implements Configuration
{
    private static function identifier(string $value): string
    {
        return 1 === preg_match('/\A[A-Za-z0-9._-]{1,64}\z/', $value) ? $value : '(invalid identifier)';
    }

    private function __construct(string $message, public readonly string|int|null $subject = null)
    {
        parent::__construct(message: $message, code: 9705);
    }

    public static function invalidDisabledRules(): self
    {
        return new self('performance.disabled_rules: expected a list of rule IDs.');
    }

    public static function unknownRule(string $id): self
    {
        return new self('performance.disabled_rules: unknown rule ' . self::identifier($id) . '.', $id);
    }

    public static function unknownSetting(string|int $key): self
    {
        return new self('performance: unknown setting ' . self::identifier((string) $key) . '; expected ' . implode(', ', PerformanceSettings::SETTINGS) . '.', $key);
    }

    public static function invalidPath(string $key): self
    {
        return new self('performance.' . self::identifier($key) . ': expected a file path.', $key);
    }
}
