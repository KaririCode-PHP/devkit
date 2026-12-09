<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use JsonException;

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

    public static function policy(string $bytes, string $expectedDigest): SecurityPolicy
    {
        self::checkDigest($bytes, $expectedDigest);

        try {
            $data = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('Invalid policy JSON.');
        }
        if (! \is_array($data)) {
            throw new InvalidArgumentException('Invalid policy document.');
        }
        $fields = [];
        foreach ($data as $key => $value) {
            if (! \is_string($key)) {
                throw new InvalidArgumentException('Invalid policy property.');
            }
            $fields[$key] = $value;
        }
        $policy = SecurityPolicy::fromArray($fields);
        $canonical = json_encode(['minimum_blocking_severity' => $policy->minimumBlockingSeverity, 'schema_version' => '1.0'], JSON_THROW_ON_ERROR);
        // Exact canonical representation rejects duplicate names and noncanonical input.
        if (! hash_equals($canonical, $bytes)) {
            throw new InvalidArgumentException('Policy document is not canonical.');
        }

        return $policy;
    }

    private static function checkDigest(string $bytes, string $expectedDigest): void
    {
        if (\strlen($bytes) > 65_536 || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $expectedDigest)
            || ! hash_equals($expectedDigest, hash('sha256', $bytes))) {
            throw new InvalidArgumentException('Owner document integrity check failed.');
        }
    }
}
