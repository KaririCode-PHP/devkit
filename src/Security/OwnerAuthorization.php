<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use RuntimeException;

/** Authorization by an independently trusted owner key, not Git or publisher attestation. */
final readonly class OwnerAuthorization
{
    private const string DOMAIN = "kcode-owner-authorization-v1\0";

    private function __construct(
        public SecurityConfiguration $configuration,
        public SecurityPolicy $policy,
        public string $revision,
        public string $sourceDigest,
        public string $evidencePublicKey,
    ) {
    }

    /** Bytes to sign externally, in a domain distinct from evidence signatures. */
    public static function payload(string $revision, string $sourceDigest, string $configurationBytes, string $policyBytes, string $evidencePublicKey): string
    {
        if (1 !== preg_match('/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/', $revision)
            || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $sourceDigest)
            || \strlen($configurationBytes) > 65_536 || \strlen($policyBytes) > 65_536
            || 32 !== \strlen($evidencePublicKey)) {
            throw new InvalidArgumentException('Invalid owner authorization input.');
        }

        return self::DOMAIN . json_encode([
            'schema_version' => '1.0', 'revision' => $revision, 'source_sha256' => $sourceDigest,
            'dirty' => false, 'configuration_sha256' => hash('sha256', $configurationBytes),
            'policy_sha256' => hash('sha256', $policyBytes), 'evidence_public_key' => bin2hex($evidencePublicKey),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    public static function verify(string $revision, string $sourceDigest, string $configurationBytes, string $policyBytes, string $evidencePublicKey, string $signature, string $ownerPublicKey): self
    {
        if (! \function_exists('sodium_crypto_sign_verify_detached')) {
            throw new RuntimeException('Owner authorization requires ext-sodium.');
        }
        if (32 !== \strlen($ownerPublicKey) || hash_equals($ownerPublicKey, $evidencePublicKey)
            || 1 !== preg_match('/\A[0-9a-f]{128}\z/', $signature)) {
            throw new InvalidArgumentException('Invalid owner authorization key or signature.');
        }
        $payload = self::payload($revision, $sourceDigest, $configurationBytes, $policyBytes, $evidencePublicKey);
        $decoded = hex2bin($signature);
        if (false === $decoded || '' === $decoded || ! sodium_crypto_sign_verify_detached($decoded, $payload, $ownerPublicKey)) {
            throw new InvalidArgumentException('Owner authorization signature rejected.');
        }

        return new self(
            TrustedPolicyLoader::configuration($configurationBytes, hash('sha256', $configurationBytes)),
            TrustedPolicyLoader::policy($policyBytes, hash('sha256', $policyBytes)),
            $revision,
            $sourceDigest,
            $evidencePublicKey,
        );
    }
}
