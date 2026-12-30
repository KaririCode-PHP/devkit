<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Admits the policy and the catalog of an assessment: their bytes must keep to a size limit, the policy must match a
 * SHA-256 pin and the catalog the digest that the policy names. The pin must come from outside the candidate.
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
    public function loadPlan(string $bytes, Sha256 $trustedDigest, string $catalogBytes): ?TrustedPolicy
    {
        $policy = $this->load(bytes: $bytes, trustedDigest: $trustedDigest, catalogBytes: $catalogBytes);

        return $policy instanceof TrustedPolicy && new TrustedPolicyEnforcement()->acceptsCatalog($policy, $catalogBytes) ? $policy : null;
    }

    public function load(string $bytes, Sha256 $trustedDigest, string $catalogBytes): ?TrustedPolicy
    {
        if (! $this->authenticates(bytes: $bytes, trustedDigest: $trustedDigest, catalogBytes: $catalogBytes)) {
            return null;
        }
        $policy = TrustedPolicyReader::read(Decoded::array(json_decode($bytes, true, self::MAX_DEPTH)) ?? []);

        return $policy instanceof TrustedPolicy && $policy->catalogSha256->matches($catalogBytes) ? $policy : null;
    }

    private function authenticates(string $bytes, Sha256 $trustedDigest, string $catalogBytes): bool
    {
        return \strlen($bytes) <= self::MAX_POLICY_BYTES
            && \strlen($catalogBytes) <= self::MAX_CATALOG_BYTES
            && $trustedDigest->matches($bytes);
    }
}
