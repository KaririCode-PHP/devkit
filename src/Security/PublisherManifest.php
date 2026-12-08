<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use RuntimeException;

/** Exact publisher assertion over one artifact identity; trusted key supplied independently. */
final readonly class PublisherManifest
{
    private const string DOMAIN = "kcode-publisher-artifact-v1\0";

    public static function payload(string $publisher, string $provider, string $version, string $architecture, string $sha256): string
    {
        if (1 !== preg_match('/\A[a-z][a-z0-9-]{0,63}\z/', $publisher)
            || 1 !== preg_match('/\A[a-z][a-z0-9-]{0,63}\z/', $provider)
            || 1 !== preg_match('/\A[A-Za-z0-9][A-Za-z0-9.+_-]{0,63}\z/', $version)
            || ! \in_array($architecture, ['x86_64', 'aarch64'], true)
            || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $sha256)) {
            throw new InvalidArgumentException('Invalid publisher artifact identity.');
        }

        return self::DOMAIN . json_encode([
            'schema_version' => '1.0', 'publisher' => $publisher, 'provider' => $provider,
            'version' => $version, 'os' => 'linux', 'architecture' => $architecture, 'sha256' => $sha256,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    public static function assertSignature(string $expectedPayload, string $signature, string $trustedPublicKey): void
    {
        if (! \function_exists('sodium_crypto_sign_verify_detached')) {
            throw new RuntimeException('Publisher verification requires ext-sodium.');
        }
        if ('' === $expectedPayload || \strlen($expectedPayload) > 1024 || 32 !== \strlen($trustedPublicKey)
            || 1 !== preg_match('/\A[0-9a-f]{128}\z/', $signature)) {
            throw new InvalidArgumentException('Invalid publisher signature input.');
        }
        $decoded = hex2bin($signature);
        if (false === $decoded || '' === $decoded || ! sodium_crypto_sign_verify_detached($decoded, $expectedPayload, $trustedPublicKey)) {
            throw new InvalidArgumentException('Publisher signature verification failed.');
        }
    }
}
