<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\InvalidDevkitConfigurationException;

/**
 * Reads an on/off setting of the environment, such as `KCODE_DOCKER=1`.
 *
 * An unset or empty variable is absent, and the caller applies its default. A value outside the closed set
 * is refused: ignoring it would run a mode that nobody chose (Specification §31.1).
 *
 * @internal
 */
final class EnvironmentSwitch
{
    /** Whether the variable is on or off; null when it is unset or empty. */
    public static function read(string $variable, mixed $value): ?bool
    {
        return match (\is_string($value) ? strtolower(trim($value)) : '') {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            '' => null,
            default => throw InvalidDevkitConfigurationException::expectedSwitch($variable),
        };
    }
}
