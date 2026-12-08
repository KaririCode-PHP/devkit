<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;

/** Explicit offline provisioning under owner and publisher trust; no implicit fallback. */
final readonly class PublishedToolProvisioner
{
    public function __construct(private ProtectedToolStore $store = new ProtectedToolStore())
    {
    }

    public function install(SecurityConfiguration $configuration, string $provider, string $trustedPublisher, string $trustedPublicKey, string $signature, string $root, string $artifact): string
    {
        $pin = $configuration->providers[$provider] ?? null;
        if (null === $pin || 'Linux' !== PHP_OS_FAMILY || $pin['path'] !== $root . '/' . $pin['sha256']) {
            throw new InvalidArgumentException('Published tool does not match owner configuration or destination.');
        }
        $expected = PublisherManifest::payload($trustedPublisher, $provider, $pin['version'], php_uname('m'), $pin['sha256']);
        PublisherManifest::assertSignature($expected, $signature, $trustedPublicKey);

        return $this->store->install($root, $artifact, $pin['sha256']);
    }
}
