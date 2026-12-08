<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use RuntimeException;

/** Detached Ed25519 signature; owner supplies independently trusted keys. */
final readonly class EvidenceSignature
{
    private const string DOMAIN = "kcode-security-evidence-v1\0";

    public static function sign(string $bytes, string $secretKey): string
    {
        self::checkBytes($bytes);
        if (! \function_exists('sodium_crypto_sign_detached')) {
            throw new RuntimeException('Evidence signing requires ext-sodium.');
        }
        if (64 !== \strlen($secretKey)) {
            throw new InvalidArgumentException('Invalid Ed25519 secret key.');
        }

        return bin2hex(sodium_crypto_sign_detached(self::DOMAIN . $bytes, $secretKey));
    }

    public static function verify(string $bytes, string $signature, string $publicKey): void
    {
        self::checkBytes($bytes);
        if (! \function_exists('sodium_crypto_sign_verify_detached')) {
            throw new RuntimeException('Evidence verification requires ext-sodium.');
        }
        if (32 !== \strlen($publicKey) || 1 !== preg_match('/\A[0-9a-f]{128}\z/', $signature)) {
            throw new InvalidArgumentException('Invalid Ed25519 verification input.');
        }
        $decoded = hex2bin($signature);
        if (false === $decoded || '' === $decoded || ! sodium_crypto_sign_verify_detached($decoded, self::DOMAIN . $bytes, $publicKey)) {
            throw new InvalidArgumentException('Evidence signature verification failed.');
        }
    }

    private static function checkBytes(string $bytes): void
    {
        if ('' === $bytes || \strlen($bytes) > 8_388_608) {
            throw new InvalidArgumentException('Invalid signed evidence size.');
        }
    }
}
