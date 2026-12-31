<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\InvalidDevkitConfigurationException;
use KaririCode\Devkit\ValueObject\ConfigurationValueShape;
use KaririCode\Devkit\ValueObject\DockerSettings;

/**
 * Reads the `docker` entry of devkit.php, and refuses a value of the wrong type.
 *
 * @internal
 */
final readonly class DockerConfiguration
{
    private const string KEY_PREFIX = 'docker.';

    /**
     * Build settings from the raw `devkit.php` → `docker` array.
     *
     * @param array<array-key, mixed> $settings
     *
     * @throws InvalidDevkitConfigurationException When a key holds a value of the wrong type.
     */
    public static function settings(array $settings, string $defaultPhpVersion): DockerSettings
    {
        return new DockerSettings(
            enabled: self::boolean($settings, 'enabled', false),
            phpVersion: self::string($settings, 'php_version') ?? $defaultPhpVersion,
            image: self::string($settings, 'image'),
            extensions: self::stringList($settings, 'extensions') ?? DockerSettings::DEFAULT_EXTENSIONS,
            packages: self::stringList($settings, 'packages') ?? [],
            ini: self::stringMap($settings, 'ini'),
            environment: self::stringMap($settings, 'environment'),
            ports: self::stringList($settings, 'ports') ?? [],
            services: self::services($settings),
            service: self::map($settings, 'service'),
        );
    }

    // ── Validation helpers ────────────────────────────────────────

    /** @param array<array-key, mixed> $settings */
    private static function boolean(array $settings, string $key, bool $default): bool
    {
        $value = $settings[$key] ?? $default;

        if (! \is_bool($value)) {
            throw InvalidDevkitConfigurationException::requiresShape(self::KEY_PREFIX . $key, ConfigurationValueShape::Boolean);
        }

        return $value;
    }

    /** @param array<array-key, mixed> $settings */
    private static function string(array $settings, string $key): ?string
    {
        $value = $settings[$key] ?? null;

        if (null === $value) {
            return null;
        }

        if (! \is_string($value) || '' === trim($value)) {
            throw InvalidDevkitConfigurationException::requiresShape(self::KEY_PREFIX . $key, ConfigurationValueShape::NonemptyString);
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $settings
     * @return list<string>|null
     */
    private static function stringList(array $settings, string $key): ?array
    {
        if (null === ($settings[$key] ?? null)) {
            return null;
        }

        return Decoded::stringList($settings[$key]) ?? throw InvalidDevkitConfigurationException::requiresShape(self::KEY_PREFIX . $key, ConfigurationValueShape::StringList);
    }

    /**
     * @param array<array-key, mixed> $settings
     * @return array<string, string>
     */
    private static function stringMap(array $settings, string $key): array
    {
        $map = self::map($settings, $key);
        $strings = [];

        foreach (array_keys($map) as $name) {
            $strings[$name] = self::scalar($key, $name, $map[$name]);
        }

        return $strings;
    }

    /** A scalar value of a map, as the string Compose receives: a boolean as 1 or 0. */
    private static function scalar(string $key, int|string $name, mixed $value): string
    {
        return match (true) {
            \is_bool($value) => $value ? '1' : '0',
            \is_string($value) => $value,
            \is_int($value), \is_float($value) => (string) $value,
            default => throw InvalidDevkitConfigurationException::requiresShape(self::KEY_PREFIX . $key . '.' . $name, ConfigurationValueShape::Scalar),
        };
    }

    /**
     * @param array<array-key, mixed> $settings
     * @return array<string, mixed>
     */
    private static function map(array $settings, string $key): array
    {
        $value = Decoded::array($settings[$key] ?? []) ?? throw InvalidDevkitConfigurationException::requiresShape(self::KEY_PREFIX . $key, ConfigurationValueShape::AssociativeArray);

        if ([] !== $value && array_is_list($value)) {
            throw InvalidDevkitConfigurationException::requiresShape(self::KEY_PREFIX . $key, ConfigurationValueShape::AssociativeArray);
        }

        return self::named($value);
    }

    /**
     * @param array<array-key, mixed> $settings
     * @return array<string, string|array<string, mixed>>
     */
    private static function services(array $settings): array
    {
        $map = self::map($settings, 'services');
        $services = [];

        foreach (array_keys($map) as $name) {
            $services[$name] = self::service($name, $map[$name]);
        }

        return $services;
    }

    /** @return string|array<string, mixed> An image name or a Compose service array */
    private static function service(int|string $name, mixed $definition): string|array
    {
        if (\is_string($definition)) {
            return $definition;
        }

        if (! \is_array($definition) || array_is_list($definition)) {
            throw InvalidDevkitConfigurationException::requiresShape(self::KEY_PREFIX . 'services.' . $name, ConfigurationValueShape::ComposeService);
        }

        return self::named($definition);
    }

    /**
     * The entries by their names as strings, in their order.
     *
     * @param array<array-key, mixed> $entries
     * @return array<string, mixed>
     */
    private static function named(array $entries): array
    {
        return array_combine(array_map(strval(...), array_keys($entries)), array_values($entries));
    }
}
