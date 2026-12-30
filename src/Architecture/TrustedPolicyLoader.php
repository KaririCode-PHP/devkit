<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Core\Decoded;

/**
 * Loads a bounded experimental policy from bytes authenticated by an
 * independently supplied SHA-256 pin. Never trust a pin from the candidate.
 *
 * @internal
 */
final readonly class TrustedPolicyLoader
{
    /** The largest policy that is read: 1 MiB. */
    public const int MAX_POLICY_BYTES = 1_048_576;

    /** The largest catalog that is read: 8 MiB. */
    public const int MAX_CATALOG_BYTES = 8_388_608;

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 16;

    /** A pinned policy whose obligations are present in the catalog. */
    public function loadPlan(string $bytes, string $trustedDigest, string $catalogBytes): ?TrustedPolicy
    {
        $policy = $this->load(bytes: $bytes, trustedDigest: $trustedDigest, catalogBytes: $catalogBytes);

        return $policy instanceof TrustedPolicy && new TrustedPolicyEnforcement()->acceptsCatalog($policy, $catalogBytes) ? $policy : null;
    }

    public function load(string $bytes, string $trustedDigest, string $catalogBytes): ?TrustedPolicy
    {
        if (! $this->authenticates(bytes: $bytes, trustedDigest: $trustedDigest, catalogBytes: $catalogBytes)) {
            return null;
        }
        $policy = TrustedPolicyReader::read(Decoded::array(json_decode($bytes, true, self::MAX_DEPTH)) ?? []);

        return $policy instanceof TrustedPolicy && hash_equals($policy->catalogSha256, hash('sha256', $catalogBytes)) ? $policy : null;
    }

    private function authenticates(string $bytes, string $trustedDigest, string $catalogBytes): bool
    {
        return \strlen($bytes) <= self::MAX_POLICY_BYTES
            && \strlen($catalogBytes) <= self::MAX_CATALOG_BYTES
            && hash_equals($trustedDigest, hash('sha256', $bytes));
    }
}
