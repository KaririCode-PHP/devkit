<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use JsonException;
use KaririCode\Devkit\Core\Decoded;

/**
 * Checks the trusted plan against the pinned catalog and authorized verifiers.
 * The catalog is experimental; membership does not establish applicability.
 *
 * @internal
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
            $catalog = Decoded::array(json_decode($catalogBytes, true, 32, JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            return false;
        }

        $ids = $this->catalogIds($catalog);

        return null !== $ids && [] !== $policy['required'] && [] === array_diff_key($policy['required'], $ids);
    }

    /** @return array<array-key, true>|null */
    private function catalogIds(mixed $catalog): ?array
    {
        if (! \is_array($catalog) || '0.1' !== ($catalog['schemaVersion'] ?? null)) {
            return null;
        }

        if (! isset($catalog['requirements']) || ! \is_array($catalog['requirements']) || ! array_is_list($catalog['requirements'])) {
            return null;
        }

        return $this->requirementIds($catalog['requirements']);
    }

    /**
     * @param list<mixed> $requirements
     * @return array<array-key, true>|null
     */
    private function requirementIds(array $requirements): ?array
    {
        $ids = [];
        foreach (array_keys($requirements) as $key) {
            $requirement = Decoded::array($requirements[$key]);
            $id = Decoded::string($requirement['id'] ?? null);
            if (! \is_string($id) || '' === $id || isset($ids[$id])) {
                return null;
            }
            $ids[$id] = true;
        }

        return $ids;
    }

    /**
     * @param TrustedPolicy $policy
     * @param array<string, mixed> $expected
     */
    public function acceptsContext(array $policy, array $expected): bool
    {
        return isset($expected['requirementId'])
            && \is_string($expected['requirementId'])
            && \array_key_exists($expected['requirementId'], $policy['required'])
            && $this->matchesCatalog($policy['catalogSha256'], $expected['subject'] ?? null)
            && $this->acceptsVerifier(
                verifiers: $policy['verifiers'],
                authorized: $policy['requirementVerifiers'][$expected['requirementId']] ?? null,
                verifier: $expected['verifier'] ?? null,
            );
    }

    private function matchesCatalog(string $catalogSha256, mixed $subject): bool
    {
        return \is_array($subject) && $catalogSha256 === ($subject['catalogSha256'] ?? null);
    }

    /** @param array<string, string> $verifiers */
    private function acceptsVerifier(array $verifiers, ?string $authorized, mixed $verifier): bool
    {
        return null !== $authorized && isset($verifiers[$authorized])
            && \is_array($verifier) && $authorized === ($verifier['id'] ?? null)
            && isset($verifier['sha256']) && \is_string($verifier['sha256'])
            && hash_equals($verifiers[$authorized], $verifier['sha256']);
    }
}
