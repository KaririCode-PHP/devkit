<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use JsonException;

/**
 * Checks the trusted plan against the pinned catalog and authorized verifiers.
 * The catalog is experimental; membership does not establish applicability.
 *
 * @phpstan-import-type TrustedPolicy from TrustedPolicyLoader
 * @psalm-import-type TrustedPolicy from TrustedPolicyLoader
 */
final readonly class TrustedPolicyEnforcement
{
    /** @param TrustedPolicy $policy */
    public function acceptsCatalog(array $policy, string $catalogBytes): bool
    {
        if (\strlen($catalogBytes) > 8_388_608 || ! hash_equals($policy['catalogSha256'], hash('sha256', $catalogBytes))) {
            return false;
        }

        try {
            /** @var mixed $catalog Untrusted until checked. */
            $catalog = json_decode($catalogBytes, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }

        if (! \is_array($catalog) || '0.1' !== ($catalog['schemaVersion'] ?? null) || ! \is_array($catalog['requirements'] ?? null) || ! array_is_list($catalog['requirements'])) {
            return false;
        }

        $ids = [];
        /** @var mixed $requirement */
        foreach ($catalog['requirements'] as $requirement) {
            if (! \is_array($requirement) || ! \is_string($requirement['id'] ?? null) || '' === $requirement['id'] || isset($ids[$requirement['id']])) {
                return false;
            }
            $ids[$requirement['id']] = true;
        }

        return [] !== $policy['required'] && [] === array_diff_key($policy['required'], $ids);
    }

    /**
     * @param TrustedPolicy $policy
     * @param array<string, mixed> $expected
     */
    public function acceptsContext(array $policy, array $expected): bool
    {
        /** @var mixed $id */
        $id = $expected['requirementId'] ?? null;
        /** @var mixed $subject */
        $subject = $expected['subject'] ?? null;
        /** @var mixed $verifier */
        $verifier = $expected['verifier'] ?? null;

        return \is_string($id) && \array_key_exists($id, $policy['required'])
            && \is_array($subject) && $policy['catalogSha256'] === ($subject['catalogSha256'] ?? null)
            && \is_array($verifier) && \is_string($verifier['id'] ?? null)
            && \is_string($verifier['sha256'] ?? null)
            && isset($policy['verifiers'][$verifier['id']])
            && hash_equals($policy['verifiers'][$verifier['id']], $verifier['sha256']);
    }
}
