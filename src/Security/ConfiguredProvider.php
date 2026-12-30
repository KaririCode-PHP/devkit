<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\ValueObject\ToolVersion;

/**
 * One provider of the owner configuration: its id, the version the owner approved and the pin it runs under.
 *
 * @internal
 */
final readonly class ConfiguredProvider
{
    /** The form of a provider id. */
    public const string ID = '/\A[a-z][a-z0-9-]{0,63}\z/';

    public function __construct(
        public string $id,
        public ToolVersion $version,
        public ProviderPin $pin,
    ) {}
}
