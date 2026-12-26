<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;

/** Digests must be obtained independently from an authenticated owner channel. */
final readonly class TrustedPolicyLoader
{
    public static function configuration(string $bytes, string $expectedDigest): SecurityConfiguration
    {
        self::checkDigest($bytes, $expectedDigest);

        return SecurityConfiguration::fromJson($bytes);
    }

    /** The origins an owner allows an active scan to attack. */
    public static function authorization(string $bytes, string $expectedDigest): ActiveScanAuthorization
    {
        self::checkDigest($bytes, $expectedDigest);

        return ActiveScanAuthorization::fromJson($bytes);
    }

    public static function portal(string $bytes, string $expectedDigest): PortalPolicy
    {
        self::checkDigest($bytes, $expectedDigest);

        return PortalPolicy::fromJson($bytes);
    }

    /**
     * @return array<string, string>
     */
    public static function portalVerifierBindings(PortalScope $scope, string $bytes, string $expectedDigest): array
    {
        self::checkDigest($bytes, $expectedDigest);

        try {
            $data = Decoded::map(json_decode($bytes, true, 16, JSON_THROW_ON_ERROR));
        } catch (JsonException $failure) {
            throw InvalidTrustedPolicyException::invalidJson($failure);
        }
        $bindings = Decoded::stringMap($data['bindings'] ?? null);
        if (null === $bindings || $scope->ownerDigest !== ($data['owner_digest'] ?? null)
            || '1.0' !== ($data['schema_version'] ?? null)) {
            throw InvalidTrustedPolicyException::invalidDocument();
        }
        self::checkPortalBindings($scope->policy, $bindings);
        ksort($bindings, SORT_STRING);
        $canonical = json_encode([
            'schema_version' => '1.0',
            'owner_digest' => $scope->ownerDigest,
            'bindings' => $bindings,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if (! hash_equals($canonical, $bytes)) {
            throw InvalidTrustedPolicyException::nonCanonicalDocument();
        }

        return $bindings;
    }

    /** @param array<string, string> $bindings */
    private static function checkPortalBindings(PortalPolicy $policy, array $bindings): void
    {
        if ([] !== array_diff($policy->required, array_keys($bindings))
            || [] !== array_diff(array_keys($bindings), $policy->required)) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }
        foreach ($bindings as $verifier) {
            if (! isset($policy->toolchain[$verifier])) {
                throw InvalidTrustedPolicyException::invalidProperty();
            }
        }
    }

    public static function policy(string $bytes, string $expectedDigest): SecurityPolicy
    {
        self::checkDigest($bytes, $expectedDigest);

        try {
            $data = Decoded::array(json_decode($bytes, true, 16, JSON_THROW_ON_ERROR));
        } catch (JsonException $failure) {
            throw InvalidTrustedPolicyException::invalidJson($failure);
        }
        if (null === $data) {
            throw InvalidTrustedPolicyException::invalidDocument();
        }
        $policy = SecurityPolicy::fromArray(Decoded::map($data) ?? throw InvalidTrustedPolicyException::invalidProperty());
        $canonical = json_encode(['minimum_blocking_severity' => $policy->minimumBlockingSeverity, 'schema_version' => '1.0'], JSON_THROW_ON_ERROR);
        // Exact canonical representation rejects duplicate names and noncanonical input.
        if (! hash_equals($canonical, $bytes)) {
            throw InvalidTrustedPolicyException::nonCanonicalDocument();
        }

        return $policy;
    }

    private static function checkDigest(string $bytes, string $expectedDigest): void
    {
        if (\strlen($bytes) > 65_536 || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $expectedDigest)
            || ! hash_equals($expectedDigest, hash('sha256', $bytes))) {
            throw InvalidTrustedPolicyException::ownerDocumentIntegrityFailed();
        }
    }
}
