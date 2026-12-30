<?php

declare(strict_types=1);

namespace KaririCode\Devkit\ValueObject;

/**
 * Holds how kcode sets up the container of a project: the `docker` entry of devkit.php, with a default for what the
 * entry leaves out.
 *
 * `kcode up` renders `.kcode/docker/` from these values, so every component shares one container definition in place of
 * its own `.docker/`, `docker-compose.yml`, `.env.example` and Makefile.
 *
 * @internal
 *
 * @since 1.2.0
 */
final readonly class DockerSettings
{
    /** PHP extensions baked into the generated image (installed by install-php-extensions). */
    public const array DEFAULT_EXTENSIONS = ['pcov', 'xdebug', 'intl', 'zip'];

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

    /** Whether `kcode up` builds the image locally (no prebuilt image configured). */
    public function buildsImage(): bool
    {
        return null === $this->image;
    }
}
