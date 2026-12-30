<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\DigestFormat;
use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;

/**
 * Digests must be obtained independently from an authenticated owner channel.
 *
 * @internal
 */
final readonly class TrustedPolicyLoader
{
    /** The largest document an owner may supply: 64 KiB. */
    public const int MAX_BYTES = 65_536;

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 16;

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
            $data = Decoded::array(json_decode($bytes, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR));
        } catch (JsonException $failure) {
            throw InvalidTrustedPolicyException::invalidJson($failure);
        }
        if (null === $data) {
            throw InvalidTrustedPolicyException::invalidDocument();
        }
        $policy = SecurityPolicyReader::read(Decoded::map($data) ?? throw InvalidTrustedPolicyException::invalidProperty());
        $canonical = json_encode(['minimum_blocking_severity' => $policy->minimumBlockingSeverity->value, 'schema_version' => '1.0'], JSON_THROW_ON_ERROR);
        // Exact canonical representation rejects duplicate names and noncanonical input.
        if (! hash_equals($canonical, $bytes)) {
            throw InvalidTrustedPolicyException::nonCanonicalDocument();
        }

        return $policy;
    }

    private static function checkDigest(string $bytes, string $expectedDigest): void
    {
        if (\strlen($bytes) > self::MAX_BYTES || 1 !== preg_match(DigestFormat::SHA256, $expectedDigest)
            || ! hash_equals($expectedDigest, hash('sha256', $bytes))) {
            throw InvalidTrustedPolicyException::ownerDocumentIntegrityFailed();
        }
    }
}
