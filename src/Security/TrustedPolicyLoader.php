<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Admits the documents an owner holds a scan to: the configuration, the policy and the authorization of an active scan.
 * Each has to be the file its SHA-256 names and to follow its schema. The digest is worth what its origin is: the
 * caller has to take it from the owner, over another way than the document.
 *
 * @internal
 */
final readonly class TrustedPolicyLoader
{
    /** The largest document an owner may supply: 64 KiB. */
    public const int MAX_BYTES = 65_536;

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 16;

    public static function configuration(string $bytes, Sha256 $expectedDigest): SecurityConfiguration
    {
        self::checkDigest($bytes, $expectedDigest);

        return SecurityConfiguration::fromJson($bytes);
    }

    /** The origins an owner allows an active scan to attack. */
    public static function authorization(string $bytes, Sha256 $expectedDigest): ActiveScanAuthorization
    {
        self::checkDigest($bytes, $expectedDigest);

        return ActiveScanAuthorization::fromJson($bytes);
    }

    public static function policy(string $bytes, Sha256 $expectedDigest): SecurityPolicy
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
        $canonical = json_encode(['minimum_blocking_severity' => $policy->minimumBlockingSeverity->value, 'schema_version' => SecurityPolicy::VERSION], JSON_THROW_ON_ERROR);
        // Exact canonical representation rejects duplicate names and noncanonical input.
        if (! hash_equals($canonical, $bytes)) {
            throw InvalidTrustedPolicyException::nonCanonicalDocument();
        }

        return $policy;
    }

    private static function checkDigest(string $bytes, Sha256 $expectedDigest): void
    {
        if (\strlen($bytes) > self::MAX_BYTES || ! $expectedDigest->matches($bytes)) {
            throw InvalidTrustedPolicyException::ownerDocumentIntegrityFailed();
        }
    }
}
