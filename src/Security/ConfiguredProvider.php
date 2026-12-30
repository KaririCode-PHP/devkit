<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * One provider of the owner configuration: its id, the version the owner approved and the pin it runs under.
 *
 * @internal
 */
final readonly class ConfiguredProvider
{
    public function __construct(
        public string $id,
        public string $version,
        public ProviderPin $pin,
    ) {}
}
