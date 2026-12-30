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
        $policy = TrustedPolicyReader::read(Decoded::array(json_decode($bytes, true, 16)) ?? []);

        return $policy instanceof TrustedPolicy && hash_equals($policy->catalogSha256, hash('sha256', $catalogBytes)) ? $policy : null;
    }

    private function authenticates(string $bytes, string $trustedDigest, string $catalogBytes): bool
    {
        return \strlen($bytes) <= 1_048_576
            && \strlen($catalogBytes) <= 8_388_608
            && hash_equals($trustedDigest, hash('sha256', $bytes));
    }
}
