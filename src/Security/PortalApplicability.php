<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;

/** Independently authorized reasons for requirements without a subject in this scope. */
final readonly class PortalApplicability
{
    /** @param array<string, string> $reasons */
    private function __construct(
        public string $contextDigest,
        public string $digest,
        public array $reasons,
    ) {}

    public static function load(PortalEvidenceContext $context, string $bytes, string $expectedDigest): self
    {
        if (\strlen($bytes) > 65_536 || ! hash_equals($expectedDigest, hash('sha256', $bytes))) {
            throw InvalidTrustedPolicyException::ownerDocumentIntegrityFailed();
        }

        try {
            $data = Decoded::map(json_decode($bytes, true, 16, JSON_THROW_ON_ERROR));
        } catch (JsonException $failure) {
            throw InvalidTrustedPolicyException::invalidJson($failure);
        }
        $reasons = Decoded::stringMap($data['not_applicable'] ?? null);
        if (null === $reasons || $context->digest !== ($data['context_digest'] ?? null)) {
            throw InvalidTrustedPolicyException::invalidDocument();
        }
        self::validateReasons($context, $reasons);
        ksort($reasons, SORT_STRING);
        $canonical = json_encode([
            'schema_version' => '1.0',
            'context_digest' => $context->digest,
            'not_applicable' => (object) $reasons,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if (! hash_equals($canonical, $bytes)) {
            throw InvalidTrustedPolicyException::nonCanonicalDocument();
        }

        return new self($context->digest, $expectedDigest, $reasons);
    }

    /** @param array<string, string> $reasons */
    private static function validateReasons(PortalEvidenceContext $context, array $reasons): void
    {
        foreach ($reasons as $requirement => $reason) {
            if ('' === trim($requirement) || '' === trim($reason) || isset($context->registry->bindings[$requirement])) {
                throw InvalidTrustedPolicyException::invalidProperty();
            }
        }
    }
}
