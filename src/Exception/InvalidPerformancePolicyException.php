<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Devkit\Performance\PerformanceSettings;
use KaririCode\Devkit\ValueObject\PrintableText;

/**
 * The `performance` settings of a project have an unknown rule, an unknown key or the wrong shape.
 *
 * @internal
 */
final class InvalidPerformancePolicyException extends InvalidArgumentException implements Configuration
{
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
        return new self('performance.disabled_rules: unknown rule ' . PrintableText::ofIdentifier($id)->text . '.', $id);
    }

    public static function unknownSetting(string|int $key): self
    {
        return new self('performance: unknown setting ' . PrintableText::ofIdentifier((string) $key)->text . '; expected ' . implode(', ', PerformanceSettings::SETTINGS) . '.', $key);
    }

    public static function invalidPath(string $key): self
    {
        return new self('performance.' . PrintableText::ofIdentifier($key)->text . ': expected a file path.', $key);
    }
}
