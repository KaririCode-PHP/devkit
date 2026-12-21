<?php

declare(strict_types=1);

namespace KaririCode\Devkit\ValueObject;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidDevkitConfigurationException;

/**
 * Immutable container-runtime settings resolved from `devkit.php` → `docker`.
 *
 * Replaces the per-component `.docker/`, `docker-compose.yml`, `.env.example`
 * and Makefile scaffolding: `kcode up` renders `.kcode/docker/` from these
 * values, so every component shares one container definition.
 *
 * @since 1.2.0
 */
final readonly class DockerSettings
{
    /** PHP extensions baked into the generated image (installed by install-php-extensions). */
    public const array DEFAULT_EXTENSIONS = ['pcov', 'xdebug', 'intl', 'zip'];

    private const string KEY_PREFIX = 'docker.';

    /**
     * @param list<string>                               $extensions  install-php-extensions arguments
     * @param list<string>                               $packages    Extra Alpine packages for the image
     * @param array<string, string>                      $ini         php.ini directives (merged over defaults)
     * @param array<string, string>                      $environment Extra environment for the php service
     * @param list<string>                               $ports       Port mappings, e.g. "8080:8080"
     * @param array<string, string|array<string, mixed>> $services    Sidecars: name → image or Compose service
     * @param array<string, mixed>                       $service     Raw Compose keys merged into the php service
     */
    public function __construct(
        public bool $enabled = false,
        public string $phpVersion = '8.4',
        public ?string $image = null,
        public array $extensions = self::DEFAULT_EXTENSIONS,
        public array $packages = [],
        public array $ini = [],
        public array $environment = [],
        public array $ports = [],
        public array $services = [],
        public array $service = [],
    ) {}

    /**
     * Build settings from the raw `devkit.php` → `docker` array.
     *
     * @param array<array-key, mixed> $settings
     *
     * @throws InvalidDevkitConfigurationException When a key holds a value of the wrong type.
     */
    public static function fromArray(array $settings, string $defaultPhpVersion): self
    {
        return new self(
            enabled: self::boolean($settings, 'enabled', false),
            phpVersion: self::string($settings, 'php_version') ?? $defaultPhpVersion,
            image: self::string($settings, 'image'),
            extensions: self::stringList($settings, 'extensions') ?? self::DEFAULT_EXTENSIONS,
            packages: self::stringList($settings, 'packages') ?? [],
            ini: self::stringMap($settings, 'ini'),
            environment: self::stringMap($settings, 'environment'),
            ports: self::stringList($settings, 'ports') ?? [],
            services: self::services($settings),
            service: self::map($settings, 'service'),
        );
    }

    /** Whether `kcode up` builds the image locally (no prebuilt image configured). */
    public function buildsImage(): bool
    {
        return null === $this->image;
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
