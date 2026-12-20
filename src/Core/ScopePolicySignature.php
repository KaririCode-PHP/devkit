<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use InvalidArgumentException;
use RuntimeException;

final class ScopePolicySignature
{
    /**
     * The public key must be provisioned outside the candidate checkout.
     * Signature and public key are raw Ed25519 bytes.
     */
    public static function verify(string $policy, string $signature, string $publicKey): void
    {
        if (! \extension_loaded('sodium')) {
            throw new RuntimeException('Policy signature verification requires sodium');
        }

        if (SODIUM_CRYPTO_SIGN_BYTES !== \strlen($signature)
            || SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== \strlen($publicKey)
            || ! sodium_crypto_sign_verify_detached($signature, $policy, $publicKey)
        ) {
            throw new InvalidArgumentException('Invalid scope policy signature');
        }
    }
}
